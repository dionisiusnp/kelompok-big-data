#!/usr/bin/env python3
"""BERTopic topic modeling over the BERTopic corpus produced by
CorpusBuilderService.

Contract (docs/overview.md §6): stdout gets exactly one JSON object on
success, exit code != 0 and a message on stderr on failure. Called by
Laravel's App\\Jobs\\RunTopicModelingJob via Process with argv as an array.

Exit codes (consumed by the job, not just "!= 0"):
  1 = generic failure
  2 = invalid parameter (caught before any model is loaded)
  3 = embedding model failed to load (e.g. no network)
  4 = resource exhaustion (out of memory)
"""
import argparse
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))

from common.io import read_jsonl, emit_result, fail  # noqa: E402
from common.stopwords_id import STOPWORDS, tokenize  # noqa: E402

DEFAULT_EMBEDDING_MODEL = "paraphrase-multilingual-MiniLM-L12-v2"


def parse_args():
    p = argparse.ArgumentParser()
    p.add_argument("--corpus", required=True, help="path to bertopic_{version}.jsonl")
    p.add_argument("--min-topic-size", type=int, required=True)
    p.add_argument("--seed", type=int, default=42)
    p.add_argument("--dataset-version", type=int, required=True)
    p.add_argument("--embedding-model", default=DEFAULT_EMBEDDING_MODEL)
    return p.parse_args()


def load_corpus(path):
    if not os.path.isfile(path):
        fail(f"Korpus tidak ditemukan: {path}")

    docs = read_jsonl(path)
    clean_ids = [d["clean_id"] for d in docs]
    texts = [d["text"] for d in docs]
    return clean_ids, texts


def validate_min_topic_size(min_topic_size):
    if not isinstance(min_topic_size, int) or min_topic_size < 2:
        fail(f"min_topic_size tidak valid: {min_topic_size} (harus bilangan bulat >= 2).", code=2)


def load_embedding_model(name):
    try:
        from sentence_transformers import SentenceTransformer

        return SentenceTransformer(name)
    except Exception as e:  # noqa: BLE001
        fail(f"Model embedding gagal diunduh/dimuat ({name}): {e}", code=3)


def topic_diversity(topic_model, topic_ids, topn=10):
    seen = set()
    total_slots = 0
    for topic_no in topic_ids:
        if topic_no == -1:
            continue
        words = [w for w, _ in topic_model.get_topic(topic_no)[:topn]]
        seen.update(words)
        total_slots += len(words)

    return len(seen) / total_slots if total_slots else 0.0


def compute_coherence(texts, assignments, topic_keywords):
    from gensim.corpora import Dictionary
    from gensim.models import CoherenceModel

    tokenized = [tokenize(t) for t in texts]
    dictionary = Dictionary(tokenized)

    topics_as_tokens = [kw for kw in topic_keywords if kw]
    if not topics_as_tokens:
        return None

    try:
        cm = CoherenceModel(
            topics=topics_as_tokens,
            texts=tokenized,
            dictionary=dictionary,
            coherence="c_v",
        )
        return round(cm.get_coherence(), 4)
    except Exception:  # noqa: BLE001 - coherence can fail on tiny/degenerate corpora
        return None


def main():
    args = parse_args()
    validate_min_topic_size(args.min_topic_size)

    clean_ids, texts = load_corpus(args.corpus)

    if len(texts) == 0:
        fail("Korpus kosong, tidak ada dokumen untuk dilatih.")

    try:
        from bertopic import BERTopic
        from hdbscan import HDBSCAN
        from sklearn.feature_extraction.text import CountVectorizer
        from umap import UMAP

        embedding_model = load_embedding_model(args.embedding_model)

        umap_model = UMAP(random_state=args.seed)
        hdbscan_model = HDBSCAN(min_cluster_size=args.min_topic_size, prediction_data=True)

        # c-TF-IDF keyword extraction otherwise keeps Indonesian function
        # words ("dan", "yang", "di") as top keywords — reuse the same
        # stopword list + min-token-length rule LDA uses (FR-6: tokenisasi
        # yang sama untuk kedua model) so topic keywords are interpretable.
        vectorizer_model = CountVectorizer(
            stop_words=list(STOPWORDS),
            token_pattern=r"(?u)\b[a-zA-Z]{3,}\b",
        )

        topic_model = BERTopic(
            embedding_model=embedding_model,
            umap_model=umap_model,
            hdbscan_model=hdbscan_model,
            vectorizer_model=vectorizer_model,
            min_topic_size=args.min_topic_size,
            calculate_probabilities=False,
        )

        topic_assignments, _ = topic_model.fit_transform(texts)
    except SystemExit:
        raise
    except MemoryError as e:
        fail(f"BERTopic gagal: memori tidak cukup ({e}).", code=4)
        return
    except Exception as e:  # noqa: BLE001
        fail(f"BERTopic gagal: {e}")
        return

    n_docs = len(texts)
    unique_topics = sorted(set(topic_assignments))

    doc_ids_by_topic = {t: [] for t in unique_topics}
    for clean_id, topic_no in zip(clean_ids, topic_assignments):
        doc_ids_by_topic[topic_no].append(clean_id)

    topics = []
    keyword_lists = []
    for topic_no in unique_topics:
        doc_ids = doc_ids_by_topic[topic_no]
        if topic_no == -1:
            keywords = []
        else:
            keywords = [w for w, _ in topic_model.get_topic(topic_no)[:10]]
            keyword_lists.append(tokenize(" ".join(keywords)))

        topics.append({
            "topic_no": int(topic_no),
            "keywords": keywords,
            "share_pct": round(len(doc_ids) / n_docs * 100, 2) if n_docs else 0.0,
            "doc_ids": doc_ids,
        })

    outlier_count = len(doc_ids_by_topic.get(-1, []))
    outlier_ratio = round(outlier_count / n_docs, 4) if n_docs else None

    coherence_cv = compute_coherence(texts, topic_assignments, keyword_lists)
    diversity = topic_diversity(topic_model, unique_topics)

    result = {
        "status": "ok",
        "algorithm": "bertopic",
        "n_docs": n_docs,
        "topics": topics,
        "metrics": {
            "coherence_cv": coherence_cv,
            "topic_diversity": round(diversity, 4),
            "outlier_ratio": outlier_ratio,
            "min_topic_size": args.min_topic_size,
            "seed": args.seed,
            "dataset_version": args.dataset_version,
            "embedding_model": args.embedding_model,
        },
    }

    emit_result(result)


if __name__ == "__main__":
    main()
