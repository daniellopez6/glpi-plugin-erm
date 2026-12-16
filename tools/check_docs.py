#!/usr/bin/env python3
"""Check that the documentation exists in every language folder.

docs/en/ must hold exactly the same file names as docs/es/, and docs/pt_BR/ must
hold at least user-manual.md, admin-guide.md and quick-guides.md.

Usage: python3 tools/check_docs.py   (exit code 1 on any difference)
"""
import os
import sys

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
DOCS = os.path.join(ROOT, "docs")
PT_REQUIRED = ("user-manual.md", "admin-guide.md", "quick-guides.md")


def names(lang: str) -> set:
    folder = os.path.join(DOCS, lang)
    if not os.path.isdir(folder):
        return set()
    return {n for n in os.listdir(folder) if n.endswith(".md")}


def main() -> int:
    problems = []
    es = names("es")
    if not es:
        problems.append("docs/es/ is missing or has no .md files")
    en = names("en")
    for n in sorted(es - en):
        problems.append(f"docs/en/{n} is missing (present in docs/es/)")
    for n in sorted(en - es):
        problems.append(f"docs/en/{n} has no counterpart in docs/es/")
    pt = names("pt_BR")
    for n in PT_REQUIRED:
        if n not in pt:
            problems.append(f"docs/pt_BR/{n} is missing")
    for p in problems:
        print(p)
    if problems:
        print(f"{len(problems)} documentation problem(s)")
        return 1
    print("docs OK")
    return 0


if __name__ == "__main__":
    sys.exit(main())
