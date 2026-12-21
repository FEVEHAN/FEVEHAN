"""The links of the design system's Markdown mirrors, for MarkdownMirrorTest.

The design system writes its mirrors from template pages whose links point
at other templates (/templates/product.html); src/mirror.py › Links turns
each into a public address by the link text. Laravel pages carry real
addresses, so the PHP converter needs no such guessing: the test replays the
design system's answers instead. This script runs src/mirror.py over every
public template exactly as tools/build.py › mirrors() does, checks the result
against templates/<page>.md, and records what each link (href, text)
resolved to.

Usage (from the Laravel root):
    python3 tests/Feature/Seo/fixtures/mirror_links.py ../design-system
"""
import json
import os
import re
import sys
from html import unescape

DS = os.path.abspath(sys.argv[1] if len(sys.argv) > 1 else os.path.join("..", "design-system"))
sys.path.insert(0, os.path.join(DS, "src"))

import mirror  # noqa: E402
import shell  # noqa: E402
from data import SITE  # noqa: E402


class Recording(mirror.Links):
    record = {}

    def __call__(self, href, text):
        url = super().__call__(href, text)
        Recording.record[f"{href}\n{text}"] = url
        return url


mirror.Links = Recording

pages = {}
for lang, folder, index in (("tr", "templates", 0), ("en", "templates/en", 1)):
    routes = {slug: SITE + pair[index] for slug, pair in shell.ROUTES.items()}

    def link(href, routes=routes):
        m = re.match(r"^/templates/(?:en/)?([\w-]+)\.html", href)
        if m:
            return routes.get(m.group(1))
        return href if href.startswith(("https://", "mailto:", "tel:")) else None

    for slug, url in routes.items():
        path = os.path.join(DS, folder, f"{slug}.html")
        if not os.path.exists(path):
            continue
        document = open(path, encoding="utf-8").read()
        title = re.search(r"<title>(.*?)</title>", document, re.S).group(1).strip()
        desc = re.search(r'<meta name="description" content="([^"]*)"', document)
        desc = unescape(desc.group(1)) if desc else ""
        Recording.record = {}
        text = mirror.markdown(document, link, url, unescape(title), desc)
        if lang == "en":
            text = text.replace("\nKaynak: <", "\nSource: <", 1)
        stored = open(os.path.join(DS, folder, f"{slug}.md"), encoding="utf-8").read()
        if text != stored:
            raise SystemExit(f"{folder}/{slug}.md is out of date: run tools/build.py in the design system first")
        pages[slug if lang == "tr" else f"en/{slug}"] = {"canonical": url, "links": Recording.record}

out = os.path.join(os.path.dirname(os.path.abspath(__file__)), "mirror-links.json")
with open(out, "w", encoding="utf-8") as fh:
    json.dump(pages, fh, ensure_ascii=False, indent=1, sort_keys=True)
    fh.write("\n")
print(f"{len(pages)} pages -> {out}")
