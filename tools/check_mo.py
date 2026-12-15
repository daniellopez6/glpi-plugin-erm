#!/usr/bin/env python3
"""Check that every locales/*.mo holds exactly the translations of its .po (binaries must match the text).

Usage: python3 tools/check_mo.py   (exit code 1 on any difference)
"""
import glob
import gettext
import os
import sys

from babel.messages import pofile

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))


def main() -> int:
    bad = 0
    for po in sorted(glob.glob(os.path.join(ROOT, "locales", "*.po"))):
        mo = po[:-3] + ".mo"
        if not os.path.exists(mo):
            print(f"{os.path.basename(po)}: missing .mo")
            bad += 1
            continue
        with open(po, "rb") as fh:
            catalog = pofile.read_po(fh)
        expected = {}
        for msg in catalog:
            if not msg.id or not msg.string or msg.fuzzy:
                continue
            if isinstance(msg.id, tuple):
                for i, s in enumerate(msg.string):
                    expected[(msg.id[0], i)] = s
            else:
                expected[msg.id] = msg.string
        with open(mo, "rb") as fh:
            actual = {k: v for k, v in gettext.GNUTranslations(fh)._catalog.items() if k != ""}
        if expected != actual:
            diff = set(expected.items()) ^ set(actual.items())
            print(f"{os.path.basename(mo)} differs from its .po ({len(diff)} entries)")
            bad += 1
        else:
            print(f"{os.path.basename(mo)}: OK ({len(actual)} entries)")
    return 1 if bad else 0


if __name__ == "__main__":
    sys.exit(main())
