#!/usr/bin/env python3
"""LDA topic modeling over the LDA corpus produced by CorpusBuilderService.

Contract (docs/overview.md §6): stdout gets exactly one JSON object on
success, exit code != 0 and a message on stderr on failure. Called by
Laravel's App\\Jobs\\RunTopicModelingJob via Process with argv as an array
(never through a shell), so no shell-injection surface here.
"""
import argparse
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))

from common.io import read_jsonl, emit_result, fail  # noqa: E402


def parse_args():
    p = argparse.ArgumentParser()
    p.add_argument("--corpus", required=True, help="path to lda_{version}.jsonl")
    p.add_argument("--k", type=int, default=None)
    p.add_argument("--search", action="store_true")
    p.add_argument("--k-min", type=int, default=3)
    p.add_argument("--k-max", type=int, default=10)
    p.add_argument("--seed", type=int, default=42)
    p.add_argument("--dataset-version", type=int, required=True)
    p.add_argument("--passes", type=int, default=10)
    p.add_argument("--alpha", default="auto")
    p.add_argument("--eta", default="auto")
    return p.parse_args()


def load_corpus(path):
    if not os.path.isfile(path):
        fail(f"Korpus tidak ditemukan: {path}")

    docs = read_jsonl(path)
    clean_ids = [d["clean_id"] for d in docs]
    tokenized = [d["tokens"] for d in docs]
    return clean_ids, tokenized


def build_model(tokenized, dictionary, corpus_bow, k, seed, passes, alpha, eta):
    from gensim.models import LdaModel

    return LdaModel(
        corpus=corpus_bow,
        id2word=dictionary,
        num_topics=k,
        random_state=seed,
        passes=passes,
        alpha=alpha,
        eta=eta,
    )


def compute_coherence(model, tokenized, dictionary):
    from gensim.models import CoherenceModel

    cm = CoherenceModel(model=model, texts=tokenized, dictionary=dictionary, coherence="c_v")
    return cm.get_coherence()


def topic_diversity(model, k, topn=10):
    seen = set()
    for topic_no in range(k):
        words = [w for w, _ in model.show_topic(topic_no, topn=topn)]
        seen.update(words)
    return len(seen) / (k * topn)


def assign_topics(model, corpus_bow, clean_ids):
    """argmax topic per document; returns dict topic_no -> list of clean_ids."""
    assignment = {}
    for clean_id, bow in zip(clean_ids, corpus_bow):
        topic_probs = model.get_document_topics(bow, minimum_probability=0.0)
        best_topic = max(topic_probs, key=lambda tp: tp[1])[0]
        assignment.setdefault(best_topic, []).append(clean_id)
    return assignment


def run_single(clean_ids, tokenized, k, seed, passes, alpha, eta, dataset_version):
    from gensim.corpora import Dictionary

    n_docs = len(tokenized)

    if k is None or k <= 1 or k > n_docs:
        fail(f"K tidak valid: {k} (harus 2..{n_docs}).")

    dictionary = Dictionary(tokenized)
    corpus_bow = [dictionary.doc2bow(doc) for doc in tokenized]

    model = build_model(tokenized, dictionary, corpus_bow, k, seed, passes, alpha, eta)
    assignment = assign_topics(model, corpus_bow, clean_ids)

    topics = []
    for topic_no in range(k):
        doc_ids = assignment.get(topic_no, [])
        keywords = [w for w, _ in model.show_topic(topic_no, topn=10)]
        topics.append({
            "topic_no": topic_no,
            "keywords": keywords,
            "share_pct": round(len(doc_ids) / n_docs * 100, 2) if n_docs else 0.0,
            "doc_ids": doc_ids,
        })

    coherence_cv = compute_coherence(model, tokenized, dictionary)
    diversity = topic_diversity(model, k)

    return {
        "status": "ok",
        "algorithm": "lda",
        "n_docs": n_docs,
        "topics": topics,
        "metrics": {
            "coherence_cv": round(coherence_cv, 4),
            "topic_diversity": round(diversity, 4),
            "outlier_ratio": None,
            "passes": passes,
            "alpha": alpha,
            "eta": eta,
            "seed": seed,
            "k": k,
            "dataset_version": dataset_version,
        },
    }


def run_search(clean_ids, tokenized, k_min, k_max, seed, passes, alpha, eta, dataset_version):
    from gensim.corpora import Dictionary

    n_docs = len(tokenized)
    dictionary = Dictionary(tokenized)
    corpus_bow = [dictionary.doc2bow(doc) for doc in tokenized]

    results = []
    for k in range(k_min, k_max + 1):
        if k <= 1 or k > n_docs:
            continue

        model = build_model(tokenized, dictionary, corpus_bow, k, seed, passes, alpha, eta)
        coherence_cv = compute_coherence(model, tokenized, dictionary)
        diversity = topic_diversity(model, k)

        results.append({
            "k": k,
            "coherence_cv": round(coherence_cv, 4),
            "topic_diversity": round(diversity, 4),
        })

    if not results:
        fail(f"Tidak ada nilai K valid pada rentang {k_min}..{k_max} untuk {n_docs} dokumen.")

    best = max(results, key=lambda r: r["coherence_cv"])

    return {
        "status": "ok",
        "algorithm": "lda",
        "mode": "search",
        "n_docs": n_docs,
        "search_results": results,
        "selected_k": best["k"],
        "reason": (
            f"K={best['k']} memiliki coherence C_v tertinggi ({best['coherence_cv']}) "
            "pada rentang yang diuji; tinjauan manual titik siku tetap disarankan."
        ),
        "metrics": {
            "seed": seed,
            "passes": passes,
            "alpha": alpha,
            "eta": eta,
            "dataset_version": dataset_version,
        },
    }


def main():
    args = parse_args()
    clean_ids, tokenized = load_corpus(args.corpus)

    if len(tokenized) == 0:
        fail("Korpus kosong, tidak ada dokumen untuk dilatih.")

    try:
        if args.search:
            result = run_search(
                clean_ids, tokenized, args.k_min, args.k_max,
                args.seed, args.passes, args.alpha, args.eta, args.dataset_version,
            )
        else:
            result = run_single(
                clean_ids, tokenized, args.k,
                args.seed, args.passes, args.alpha, args.eta, args.dataset_version,
            )
    except SystemExit:
        raise
    except Exception as e:  # noqa: BLE001 - surface any training failure cleanly
        fail(f"LDA gagal: {e}")
        return

    emit_result(result)


if __name__ == "__main__":
    main()
