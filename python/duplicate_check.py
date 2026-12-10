#!/usr/bin/env python3
"""SCCMS duplicate complaint finder.

Reads JSON on stdin:  {"text": "...", "candidates": [{"id": 1, "text": "..."}], "threshold": 0.4}
Writes JSON on stdout: {"matches": [{"id": 1, "score": 0.82}, ...]}   (best 5, highest first)

Method: TF-IDF vectors (words + word pairs) compared with cosine similarity.
Standard library only, so there is nothing to install. It only SUGGESTS matches;
a human always decides, and complaints are never merged automatically.
"""
import json
import math
import re
import sys
from collections import Counter

STOP = set("""a an and or of to in on at is are was were be been it its this that these those for with from by as not no
has have had we they i my our their there since very but so if when which who what where how can could would should
please sir madam kindly also just still again""".split())


def stem(word):
    for suffix in ("ing", "ed", "es", "s"):
        if word.endswith(suffix) and len(word) - len(suffix) >= 3:
            return word[: -len(suffix)]
    return word


def tokens(text):
    words = [stem(w) for w in re.findall(r"[a-z0-9]+", text.lower()) if w not in STOP and len(w) > 1]
    return words + [a + "_" + b for a, b in zip(words, words[1:])]


def main():
    data = json.load(sys.stdin)
    candidates = data.get("candidates", [])
    threshold = float(data.get("threshold", 0.4))
    docs = [tokens(data["text"])] + [tokens(c["text"]) for c in candidates]

    n = len(docs)
    df = Counter()
    for d in docs:
        df.update(set(d))
    idf = {t: math.log((1 + n) / (1 + k)) + 1 for t, k in df.items()}

    def vectorise(doc):
        v = {t: c * idf[t] for t, c in Counter(doc).items()}
        return v, math.sqrt(sum(x * x for x in v.values()))

    target, target_norm = vectorise(docs[0])
    matches = []
    if target_norm:
        for cand, doc in zip(candidates, docs[1:]):
            vec, norm = vectorise(doc)
            if not norm:
                continue
            score = sum(w * vec.get(t, 0.0) for t, w in target.items()) / (target_norm * norm)
            if score >= threshold:
                matches.append({"id": cand["id"], "score": round(score, 3)})
    matches.sort(key=lambda m: -m["score"])
    json.dump({"matches": matches[:5]}, sys.stdout)


if __name__ == "__main__":
    try:
        main()
    except Exception as exc:  # PHP treats a non-zero exit as "duplicate check unavailable"
        sys.stderr.write(str(exc))
        sys.exit(1)
