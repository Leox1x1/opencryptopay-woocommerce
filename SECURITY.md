# Security and release checklist

This alpha handles payment decisions. Use a disposable staging store with test data. No independent security audit has been performed. Never use live credentials or customer records in tests.

## Before a release

- Build again on a clean, trusted machine. Review every tracked file and lockfile. Inspect the final archive and verify checksums through an independent channel.
- Confirm ownership, network and checksum of every address with the receiving wallet. Syntax checks alone cannot verify ownership. Never put private keys, recovery phrases or wallet exports into the app.
- Assign each address once across **all** stores. Keep a durable reservation history even after cancellations and backups. Do not reuse an address after restoring a database snapshot.
- Protect rate and explorer credentials. Redact outbound URLs and headers from traces. Etherscan uses a query key. Review API quotas and privacy obligations before posting receiving addresses to providers.
- Verify confirmation policy, clock synchronization, provider response formats, rate freshness and rounding per asset. Explorers and the price service are trusted. A malicious or faulty response may produce incorrect settlement. For real value, independently verify settlement using trusted infrastructure.
- Test simultaneous workers, repeated checkout, interrupted delivery, inventory exhaustion, revoked orders and refunds. Authenticate checkout, apply rate limits and keep customer pages out of shared caches.
- Only exact, single-transaction transfers within the 30-minute block timestamp window are considered. Late payments, overpayments, underpayments, split transfers and chain reorganizations need manual reconciliation. No automatic refunds. The current adapters inspect a bounded recent history. They can miss older transfers.
- The software charges no application fee. Network fees, API plans and hosting costs may apply.

## Reporting a concern

Contact the maintainer privately through GitHub's security reporting feature if enabled. Otherwise ask for a private channel without sharing sensitive details. Include version, affected asset, expected outcome and a minimal example with fictional data. Never post secrets, customer identifiers or live order information.
