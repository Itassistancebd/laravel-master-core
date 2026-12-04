# Phase 17 Publisher Trust Store Governance Proposal

**Status: proposal only; no production trust source or publisher is approved.** This document defines a recommended governance boundary for a future implementation. It does not authorize trust-store deployment, publisher registration, plugin activation, database access, or execution. The current `UnavailablePublisherTrustStore` remains the only production binding until a separate owner decision approves both the authority model and a concrete trust source.

## Security states

These states are independent and must not be collapsed:

1. **Signature validity:** a supported cryptographic signature matches the exact package identity, version, and package content under the identified public key.
2. **Publisher identity verification:** an accountable organization/person has been verified out of band and bound to the immutable publisher ID. A signature alone proves control of a key, not the legal identity behind it.
3. **Publisher trust approval:** an owner-authorized review approves that verified publisher and specific public key for the stated scope and time period.
4. **Activation authorization:** separate host-owned desired state and all required execution/security gates. Publisher trust can never activate a package. P-04, P-05 and applicable lifecycle approvals remain independent.

Discovery and manifest validity are earlier data-validation stages. Unknown, unsigned, unverifiable, revoked, compromised, malformed, or trust-store-unavailable packages remain inactive and ineligible.

## Proposed ownership and approval authority

- The application owner must designate a **Core Security Owner** role accountable for the trust policy and trust-store service. No current person or team is named here.
- Publisher approval should require two distinct authorized people: one trust administrator prepares the case and one independent approver confirms it. Both role assignments and emergency exceptions require explicit owner approval.
- Developers, package authors, runtime processes, and publisher-supplied manifests have no trust-administration authority. Plugin packages cannot self-register or modify trust records.
- Production registration remains blocked until the owner records the named authority, separation-of-duties policy, appeal/review process, and operational coverage.

## Publisher identity and public-key registration

Each approval case should contain a stable publisher ID, legal/organizational identity evidence, verified domain or equivalent control, independently verified contact, package namespace scope, support/security contact, and review/expiry dates. Verify identity through an independently sourced channel, not solely through the package, submitted key, or contact information in the same request. Record the evidence reference and reviewers without copying unnecessary personal data into runtime records.

Register public keys only. The trust administrator should validate key encoding and algorithm policy, enforce RSA of at least 2048 bits for current `rsa-sha256-v1`, compute and record a SHA-256 public-key fingerprint, bind the key to exactly one publisher ID and unique key ID, and set explicit status and effective dates. Private keys remain with publishers in protected signing systems and are never uploaded to Core or stored in package directories. Future changes to algorithms or minimum strength require review and a versioned protocol change.

## Rotation, revocation, and compromise

- **Rotation:** approve the new key independently, verify proof of possession using an out-of-band challenge, and publish it under a new key ID. An overlap is allowed only for an explicitly bounded period with both keys independently approved. The current sidecar has no trusted signing timestamp, so a package signed by an old key cannot establish that it predates revocation. Therefore revocation takes effect immediately; old signatures become untrusted regardless of package timestamp. Re-sign affected packages with the new key when needed.
- **Key revocation:** revoke one key ID; all packages signed by that key become untrusted at the next verification. Preserve the prior record and audit history; never reuse the key ID.
- **Publisher revocation:** revoke the publisher and make every key under that publisher untrusted. Preserve records for investigation and prevent re-registration under a new ID from bypassing the decision without a new owner review.
- **Compromise:** treat suspected private-key disclosure as urgent. Revoke the compromised key immediately, or the publisher if scope is uncertain; invalidate cached verification outcomes; identify all packages signed by the key; retain evidence; notify the publisher through verified channels; require independent re-verification and a new key before any reconsideration. Do not automatically accept replacement packages or restore trust.

## Record integrity, audit, backup, and recovery

The future backing source must be outside plugin package storage and outside package-controlled Composer autoload. It must authenticate its records and detect unauthorized modification, rollback, duplication, malformed status, and stale versions. A source that cannot prove record integrity or monotonic update state is unavailable and must fail closed. The `PublisherTrustStore` interface is read-only to discovery; future administration should be a separately secured service, not a package callback or plugin lifecycle writer.

Append an audit event for every request, approval, denial, key addition/rotation/revocation, publisher suspension/revocation, compromise report, recovery, and emergency action. Record actor IDs, independent approver IDs, timestamps from the trusted host, publisher/key IDs and fingerprints, prior/new states, reason, evidence/ticket reference, and outcome. Protect audit records against alteration and deletion; never record private keys or signature secrets.

Backups must be encrypted, access-controlled, versioned, integrity-checked, and tested for restore. Restore requires independent authorization and replay/rollback checks against the latest trusted audit/version state. If current state cannot be confirmed after restore, return unavailable and trust nothing until reconciliation is completed.

## Availability and source decision

The trust-store lookup has no implicit fallback. Missing source, connection failure, timeout, corrupt data, integrity failure, stale state, or unsupported schema returns unavailable/unverifiable and keeps every affected package ineligible. Do not fall back to environment variables, local files, Composer metadata, package contents, a database connection, or a hardcoded key. The current `UnavailablePublisherTrustStore` deliberately implements this behavior. No concrete production source is approved, so this proposal does not select one.

## Owner decisions required before implementation

The owner must separately approve the accountable roles and separation of duties, identity evidence standard, namespace scope, trust record schema and integrity root, concrete source and availability model, audit retention/protection, backup/recovery plan, rotation overlap policy, revocation effective time, incident response, and operational monitoring. Only then may a separately authorized batch implement a trust source. P-04 remains NO-GO and plugin execution remains disabled until its independent acceptance requirements pass.
