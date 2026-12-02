import json
import sys


def read_jsonl(path):
    """Read a .jsonl corpus file produced by App\\Services\\CorpusBuilderService.

    Each line is one JSON object. Returns a list of dicts.
    """
    docs = []
    with open(path, "r", encoding="utf-8") as f:
        for line in f:
            line = line.strip()
            if not line:
                continue
            docs.append(json.loads(line))
    return docs


def emit_result(result):
    """Write the final result as a single JSON line to stdout (the contract
    Laravel's Process call parses). Must be the ONLY thing printed to stdout.
    """
    print(json.dumps(result, ensure_ascii=False))


def fail(message, code=1):
    """Print an error to stderr and exit with a non-zero code, matching the
    contract in docs/overview.md §6 (exit code != 0, message to stderr).
    """
    print(message, file=sys.stderr)
    sys.exit(code)
