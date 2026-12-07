#!/usr/bin/env python3
"""One-off investigation: does stripping emoji change the sentence-transformer
embedding BERTopic uses for clustering? Not wired into the pipeline — this is
a diagnostic script run once to answer the question, with findings written up
in docs/feature-documentation.md.

Usage: ml/.venv/bin/python3 ml/experiments/emoji_impact.py
"""
import re
import sys

EMOJI_PATTERN = re.compile(
    "[\U0001F300-\U0001FAFF☀-➿]+",
    flags=re.UNICODE,
)

EMBEDDING_MODEL = "paraphrase-multilingual-MiniLM-L12-v2"

# Real samples pulled from reviews_clean.text_light (clean_id noted per line).
SAMPLES = [
    (18, "I do take my bachelor degree here in Visual Communication Design, and I "
         "was very very very satisfied with the supportive lecturer and the overall "
         "academic service, from my last visit I noticed theres a wonderful garden "
         "in front of the location now. I love this place so damn much! ☺️✨"),
    (23, "Banyak yang komen negatif di ulasan google ini, cuma ya mereka² ini lah "
         "yang tidak mampu secara mental dan logika belajar disini 😁, saya yakin "
         "80% sukses, 20% milik tuhan dan privilege."),
    (24, "Kampusse keren, nyaman, serasa belajar di rumah sendiri. Suasana asik "
         "lingkungan ne saling support & mendukung. RECOMMENDED BANGET😍🥰"),
    (27, "Terus di sini bersih pol, dan setelah lulus ternyata skrg kebun apple 🍎 "
         "alias iMac semua 😭😭 iriiii"),
    (31, "keren bisa melayani 1000++ pendaftar vaksin menjelang lebaran 2022. good "
         "job buat Undika, terus tingkatkan kualitas pelayanan ✨"),
]


def cosine_similarity(a, b):
    import numpy as np

    a, b = np.array(a), np.array(b)
    return float(np.dot(a, b) / (np.linalg.norm(a) * np.linalg.norm(b)))


def main():
    try:
        from sentence_transformers import SentenceTransformer
    except ImportError:
        print("sentence-transformers belum terinstall. Jalankan: pip install -r ml/requirements.txt", file=sys.stderr)
        sys.exit(1)

    model = SentenceTransformer(EMBEDDING_MODEL)

    print(f"{'clean_id':<10}{'cosine_sim':<12}{'emoji_removed'}")
    print("-" * 70)

    similarities = []
    for clean_id, text in SAMPLES:
        stripped = EMOJI_PATTERN.sub("", text).strip()
        stripped = re.sub(r"\s+", " ", stripped)

        emb_with = model.encode(text)
        emb_without = model.encode(stripped)

        sim = cosine_similarity(emb_with, emb_without)
        similarities.append(sim)

        emoji_found = EMOJI_PATTERN.findall(text)
        print(f"{clean_id:<10}{sim:<12.4f}{' '.join(emoji_found)}")

    avg = sum(similarities) / len(similarities)
    print("-" * 70)
    print(f"Rata-rata cosine similarity (dengan vs tanpa emoji): {avg:.4f}")
    print(f"Minimum: {min(similarities):.4f} | Maximum: {max(similarities):.4f}")
    print()
    print("Interpretasi: 1.0 = identik (emoji tidak berpengaruh sama sekali),")
    print("semakin jauh dari 1.0 = emoji mengubah makna vektor embedding.")


if __name__ == "__main__":
    main()
