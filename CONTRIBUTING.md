# Contributing

Start with the tests in README.md. Keep changes focused and add a deterministic fixture for each new behavior. Use invented orders and synthetic transfers. Keep network access out of tests.

Changes to settlement must document the provider fields, time units, network, confirmation semantics, rounding and failure handling. Include cases for a wrong recipient, stale transfer, provider failure and duplicate delivery. Explain any schema change and how to recover if it fails.

Run the CI commands locally before submitting a pull request. Follow SECURITY.md for security-sensitive reports.
