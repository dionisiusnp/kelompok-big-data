# Mirror of App\Support\StopwordsId (PHP). Keep both lists in sync manually —
# this copy exists so BERTopic's documents can be tokenized the same way as
# LDA's when computing Coherence C_v for FR-6 (same corpus & tokenization for
# both algorithms).

GENERAL = [
    "yang", "untuk", "dengan", "dan", "di", "ke", "dari", "ini", "itu", "ada",
    "tidak", "juga", "akan", "saya", "kami", "kita", "mereka", "dia", "anda", "kamu",
    "adalah", "atau", "karena", "jika", "maka", "tapi", "tetapi", "namun", "serta",
    "oleh", "pada", "dalam", "sudah", "belum", "masih", "telah", "sangat", "lebih",
    "paling", "bisa", "dapat", "harus", "perlu", "ingin", "mau", "agar", "supaya",
    "saat", "ketika", "waktu", "tahun", "hari", "bulan", "satu", "dua", "tiga",
    "bagi", "antara", "terhadap", "sebagai", "sebuah", "suatu", "para", "semua",
    "setiap", "banyak", "sedikit", "hanya", "saja", "pun", "lah", "kah", "nya",
    "yaitu", "yakni", "seperti", "lainnya", "lain", "begitu", "demikian",
]

DOMAIN = [
    "kampus", "universitas", "undika", "dinamika", "stikom", "surabaya", "kampusnya",
]

STOPWORDS = set(GENERAL) | set(DOMAIN)

MIN_TOKEN_LENGTH = 3


def tokenize(text):
    """Tokenize a sentence the same way CorpusBuilderService tokenizes
    text_clean for LDA: split on whitespace, drop tokens < 3 chars, drop
    stopwords. Used to tokenize BERTopic's text_light documents for a
    coherence calculation comparable to LDA's.
    """
    words = text.lower().split()
    return [w for w in words if len(w) >= MIN_TOKEN_LENGTH and w not in STOPWORDS]
