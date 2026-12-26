"""Distribute complete PHPUnit suites across isolated CI runners."""

from pathlib import Path
import json
import xml.etree.ElementTree as ET


def suite_matrix(config: Path, parallelism: int = 10) -> list[str]:
    weights = {}
    for suite in ET.parse(config).findall("./testsuites/testsuite"):
        name = suite.attrib["name"]
        if name in weights or "," in name or not name.strip():
            raise ValueError(f"Invalid or duplicate test suite: {name!r}")
        # Estimate work without booting Laravel or executing any application code.
        files = set()
        for directory in suite.findall("directory"):
            files.update((config.parent / directory.text).rglob("*Test.php"))
        for excluded in suite.findall("exclude"):
            files = {p for p in files if not p.is_relative_to(config.parent / excluded.text)}
        weights[name] = sum(path.read_bytes().count(b"function test") for path in files) or 1
    if not weights:
        raise ValueError("No test suites in phpunit.xml")

    buckets = [[] for _ in range(min(parallelism, len(weights)))]
    totals = [0] * len(buckets)
    for name in sorted(weights, key=weights.get, reverse=True):
        lightest = totals.index(min(totals))
        buckets[lightest].append(name)
        totals[lightest] += weights[name]
    return [",".join(group) for group in buckets]


if __name__ == "__main__":
    print(json.dumps(suite_matrix(Path(__file__).resolve().parents[1] / "phpunit.xml")))
