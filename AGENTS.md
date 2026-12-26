# AI Agent Operating Guidelines (`AGENTS.md`)

This file defines the operating rules, conventions, architecture, and quality gates for AI coding agents pairing inside `facile-it/php-openid-client`.

---

## 1. Project Identity & Scope

- **Repository**: `facile-it/php-openid-client`
- **Purpose**: An OpenID Connect Relying Party (client) library for PHP 8.2+.
- **Standards Implemented**:
  - OpenID Connect Core 1.0 (Authorization Code, Implicit, and Hybrid flows)
  - OpenID Connect Discovery 1.0
  - OpenID Connect Dynamic Client Registration 1.0 (RFC 7591)
  - OAuth 2.0 (RFC 6749)
  - OAuth 2.0 Form Post Response Mode
  - OpenID Connect Refresh Token Grant
  - JWT Client Authentication: `client_secret_jwt` (HMAC SHA-2) and `private_key_jwt` (RSA/EC with `kid`)
  - Aggregated and Distributed Claims (OIDC Core §5.6)
- **PSR Compliance**: PSR-7 (HTTP Messages), PSR-17 (HTTP Factories), PSR-18 (HTTP Client via `php-http/discovery`).

---

## 2. Directory Structure

```text
.
├── src/                        # Core library source code
│   ├── AuthMethod/             # Client authentication handlers (Basic, Post, JWT, None)
│   ├── Client/                 # Client metadata, ClientBuilder, and JWKS provider
│   ├── Exception/              # Domain exceptions (OAuth2Exception, RemoteException, etc.)
│   ├── Issuer/                 # Issuer metadata, DiscoveryProvider, WebFingerProvider
│   ├── Service/                # High-level protocol services:
│   │   ├── AuthorizationService.php
│   │   ├── UserInfoService.php
│   │   └── RegistrationService.php
│   ├── Session/                # AuthSession handling for state, nonce, and PKCE
│   └── Token/                  # TokenSet, TokenSetFactory, and claims models
├── tests/                      # Core library unit tests (PHPUnit)
├── conformance/                # OpenID Foundation Certification test harness
│   ├── bin/console             # Symfony CLI console entry point
│   ├── src/Client/             # ConformanceApiClient (REST communication with OIDF suite)
│   ├── src/Plan/               # TestPlan definitions matching official OIDF plans
│   ├── src/Provider/           # PlanProvider and ImplementationProvider
│   ├── src/Runner/             # RpTestRunner and RemoteInstanceVerifier
│   └── src/RpTest/             # Test module implementations
└── .agents/                    # Project-level agent skills and instructions
    └── skills/
        ├── oidf-conformance-harness/
        └── oidc-certification-evidence/
```

---

## 3. Core Guardrails for AI Agents

1. **Breaking Changes Require User Approval**:
   - Any breaking change to the public API, interfaces, method signatures, or return types must be explicitly proposed, discussed, and approved by the user before implementation.
2. **Git Commit Conventions**:
   - Format: Conventional Commits (`fix: ...`, `refactor: ...`, `test: ...`, `feat: ...`, `chore: ...`).
   - Granularity: Dedicated single-purpose commits. Do not lump unrelated refactors or changes together.
   - Changelog: Update `CHANGELOG.md` under `## [Unreleased]` for user-facing changes, features, security updates, or bug fixes following Keep a Changelog conventions.

---

## 4. Local Quality Gates

Always run and verify all four quality gates before considering any task complete:

```bash
# 1. Code Style (PHP CS Fixer)
# Note: Dry-run MUST include --allow-risky=yes or CI will fail on risky rules.
composer cs-check                      # or: vendor/bin/php-cs-fixer fix --dry-run --diff --allow-risky=yes
composer cs-fix                        # to automatically apply fixes

# 2. Rector (Type modernization & dead code)
vendor/bin/rector --dry-run            # preview changes
vendor/bin/rector                      # apply changes

# 3. Psalm Static Analysis
vendor/bin/psalm --no-cache            # must report 0 issues

# 4. PHPUnit Unit Tests
vendor/bin/phpunit                     # all 255 tests must pass
```

### Psalm Guidelines:
- Do not suppress issues with `@psalm-suppress` without a clear type-safety justification.
- If editing `psalm-baseline.xml`, be aware that `--update-baseline` may omit entries for `DeprecatedClass`. If necessary, add baseline entries manually with exact code snippets.

---

## 5. Conformance Test Harness (`conformance/`)

The harness in `conformance/` validates client compliance against the official OpenID Foundation Java Conformance Suite (`https://www.certification.openid.net`).

### CLI Usage:
```bash
# Set your API token from certification.openid.net
export CONFORMANCE_TOKEN="eyJhbGciOi..."

# Run a specific certification profile
php conformance/bin/console test -p code-basic

# Run an individual module and display its code snippet for OIDF submission
php conformance/bin/console test -p code+id_token+token-hybrid -t rp-id_token-missing-c_hash -i

# Run multiple profiles ignoring intermediate errors
php conformance/bin/console test -p configuration -p refresh_token --ignore-errors
```

### Key Conformance Invariants:
1. **Stateless Dynamic Plan Resolution**:
   - Plan IDs are transient MongoDB identifiers on the remote server. The harness dynamically resolves all account plans via `GET /api/plan?start=0&length=1000`.
2. **Zero False Positives via Remote Verification**:
   - A test must **never** be considered passed based only on a local PHPUnit `try / catch`. `RpTestRunner` calls `RemoteInstanceVerifier`, which polls `/api/info/<instanceId>` to verify `result === 'PASSED'` (or `WARNING`).
3. **Alias Hygiene & Background Timers**:
   - Negative tests (where the client rejects an invalid token and halts) trigger a 5-second background sleep on the OIDF server (`waitTimeoutSeconds = 5`). `RemoteInstanceVerifier` polls until `status === 'FINISHED'` to let this timer expire naturally before releasing the alias. Starting another test prematurely triggers `Stopping test due to alias conflict`.
   - Positive tests **must** complete their flow by invoking `$userInfoService->getUserInfo($client, $tokenSet)` to avoid leaving the server waiting indefinitely.
4. **Preserve Explicit `--show-implementation` Code**:
   - The `-i` option extracts the `execute()` method via Reflection (`ImplementationProvider`) to generate evidence for OIDF certification reviewers. Keep `execute()` bodies explicit, linear, and self-contained; do not hide core protocol calls inside opaque helpers.

---

## 6. Critical Protocol & Security Rules

1. **Mandatory `c_hash` Check in Hybrid Flows (OIDC Core §3.3.2.11)**:
   - When the authorization endpoint returns both `code` and `id_token`, the ID Token **must** contain `c_hash`.
   - `ClaimChecker` in `facile-it/php-jose-verifier` only runs if `c_hash` is present in the payload. Therefore, `AuthorizationService::callback` explicitly asserts `c_hash` presence via `assertCHashPresent()` before calling the token endpoint.
2. **Mandatory `at_hash` Check (OIDC Core §3.2.2.9)**:
   - When an `access_token` is issued from the authorization endpoint, `at_hash` is required in the ID Token and validated via `assertAtHashPresent()`.
3. **Asymmetric Assertions (`private_key_jwt`) Require `'kid'`**:
   - RFC 7515 §4.1.4 and OIDC Core §9 require asymmetric client assertion JWTs to include the `'kid'` header identifying the public key in the client's JWK Set. `PrivateKeyJwt` must populate `kid` in the JWS protected header.
4. **Implicit Flow Client Registration**:
   - Public clients in implicit flows (`id_token`, `id_token token`) must register with `token_endpoint_auth_method: 'none'`, and do not receive `client_secret_expires_at`.
5. **RFC 9864 Edwards Curve Algorithms**:
   - The polymorphic identifier `EdDSA` is deprecated by RFC 9864 §4.1.2. The library registers fully-specified `Ed25519` and `Ed448`. Do not reintroduce `Algorithm\EdDSA`.
