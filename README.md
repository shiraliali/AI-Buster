
#  AI Buster

AI Buster is a free, open-source tool that looks for signs of AI involvement in PHP and browser JavaScript.



## Demo

Aceess to latest version deployed: [AI Buster Demo](https://ai-buster.awizhe.com)


## 🔗 Links
[![Buy Me A Coffe](https://img.shields.io/badge/buy_me_A_Coffe-000?style=for-the-badge&logo=ko-fi&logoColor=white)](https://daramet.com/aly)

[![twitter](https://img.shields.io/badge/twitter-1DA1F2?style=for-the-badge&logo=twitter&logoColor=white)](https://twitter.com/aly)


## Installation

Serve the repository on a PHP 8.0+ server with the tokenizer extension enabled. The analyzer runs locally and uses zero LLM tokens per request.

## Analysis API

Send a form-encoded `POST` to `/api/analyze` with the source in the `data` field. The PHP file is available at `/api/analyze.php` on servers without an extensionless route. The endpoint accepts up to 128 KiB of UTF-8 code, including snippets in a single Markdown code fence.

The JSON response includes:

| Field | Meaning |
|---|---|
| `analyze_result` | Human-readable result |
| `analyze_score` | Heuristic score as `n/100`, or `NA/100` for inconclusive input |
| `status` | `analyzed` or `inconclusive` |
| `language` | `php`, `javascript`, or `null` |
| `reason` | Machine-readable reason for an inconclusive result, or `null` |
| `evidence` | Matched clues with an ID, summary, score contribution, and up to three original input line numbers |

The score reflects patterns such as explicit AI attribution, template placeholders, repeated validation or fallback logic, and detailed PHP header comments that document response codes used in the code. These patterns can surface clues in generated code without an attribution comment. Human-written code can share these patterns. A completed scan with no matching clues returns `0/100` and leaves authorship undetermined. Inconclusive results cover code that is too short, unsupported, or otherwise unsuitable for analysis. Browser JavaScript recognition uses lexical patterns and balanced delimiters. PHP uses its native tokenizer.

## Verification

```sh
php tests/analyzer_test.php
php tests/benchmark.php
```

For comparison with the historical analyzer, export the baseline and pass its directory to the benchmark.

```sh
baseline_dir=$(mktemp -d)
git archive 0052388 | tar -xf - -C "$baseline_dir"
php tests/benchmark.php --legacy "$baseline_dir"
```

The included corpus has two historical human examples and two model-generated examples per language, plus input controls. The benchmark reports flags at 60 points, missed generated examples, abstentions, and runtime errors. It also reports a historical comparison with three PCRE syntax repairs applied in the benchmark process. The corpus is too small to establish detection accuracy, and its generated examples did not trigger a flag.

Use `--corpus path.jsonl` for a held-out corpus. Each line is a JSON object with a unique `id`, a `language` of `php` or `javascript`, a `label` of `human`, `generated`, `mixed`, or `control`, and the source string in `code`. Use a null language for prose controls. Keep the JavaScript cases browser-specific, and keep whole repositories and related tasks in the same split.
