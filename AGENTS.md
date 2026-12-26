# AI Agent Operating Guidelines (`AGENTS.md`)

This file defines the operating rules, conventions, architecture, and quality gates for AI coding agents pairing inside `facile-it/php-openid-client`.

---

## Skills Routing

When working on specialized domains, refer to the project skills in `.agents/skills/`:

| Task Domain | Skill Path | Purpose |
|---|---|---|
| **Conformance Test Harness** | `.agents/skills/oidf-conformance-harness/SKILL.md` | Running the CLI (`bin/console test`), debugging remote OIDF instances, resolving alias conflicts, and Spring REST API behaviors. |
| **OIDC Certification & Evidence** | `.agents/skills/oidc-certification-evidence/SKILL.md` | Authoring test implementations for `--show-implementation` (`-i`), profile matrix mapping, and protocol applicability rules. |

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
  - RFC 8705 (MTLS), RFC 9101 (JAR), RFC 9470 (JWT Introspection Response)
- **PSR Compliance**: PSR-7 (HTTP Messages), PSR-17 (HTTP Factories), PSR-18 (HTTP Client via `php-http/discovery`).
- **PHP Baseline Compatibility**: Code in `src/` must remain strictly compatible with **PHP 8.2**. Never use features introduced in PHP 8.3+ (e.g. typed class constants, `json_validate()`, dynamic class constant fetch). CI runs against a matrix of PHP 8.2 through 8.6.
- **Dependency Management**: Keep external dependencies minimal. Never add runtime dependencies without prior discussion and user approval. Validate constraints with `composer check-platform-reqs`.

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

## 3. Core Guardrails & Git Conventions

1. **Breaking Changes Require User Approval**:
   - Any breaking change to the public API, interfaces, method signatures, or return types must be explicitly proposed, discussed, and approved by the user before implementation.
2. **Branching Strategy**:
   - **Base Branch**: `master`.
   - **Branch Naming**: `fix/<short-description>`, `feat/<short-description>`, `refactor/<short-description>`, `chore/<short-description>`.
3. **Git Commit & PR Conventions**:
   - Format: Conventional Commits (`fix: ...`, `refactor: ...`, `test: ...`, `feat: ...`, `chore: ...`).
   - Granularity: Dedicated single-purpose commits. Do not lump unrelated refactors or changes together. Keep a clean commit history without intermediate WIP commits in final pull requests.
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
vendor/bin/phpunit                     # all unit tests must pass (0 failures, 0 errors)
```

### Psalm Guidelines:
- Do not suppress issues with `@psalm-suppress` without a clear type-safety justification.
- If editing `psalm-baseline.xml`, be aware that `--update-baseline` may omit entries for `DeprecatedClass`. If necessary, add baseline entries manually with exact code snippets.

---

## 5. Conformance Test Harness Overview (`conformance/`)

The harness in `conformance/` validates client compliance against the official OpenID Foundation Java Conformance Suite (`https://www.certification.openid.net`).

For comprehensive execution procedures, REST API signatures, and remote troubleshooting, consult `.agents/skills/oidf-conformance-harness/SKILL.md`.

### Core Invariants:
1. **Dynamic Plan Resolution**: All plans are resolved dynamically via `GET /api/plan?start=0&length=1000`. No static plan ID files are used.
2. **Zero False Positives via Remote Verification**: Local `try / catch` assertions are never sufficient on their own. `RemoteInstanceVerifier` validates that `/api/info/<instanceId>` reaches `status === 'FINISHED'` with `result === 'PASSED'` (or `WARNING`).
3. **Preserve Explicit `--show-implementation` Code**: Test `execute()` methods must remain explicit and linear so that Reflection (`ImplementationProvider`) can extract clean evidence for official OIDF certification forms.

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
