---
name: oidf-conformance-harness
description: Use when running, debugging, or extending the OpenID Foundation (OIDF) conformance test harness in conformance/ for OpenID Connect client certification.
version: 1.0.0
metadata:
  tags: [openid, conformance, testing, php, certification]
---

# OIDF Conformance Test Harness

## Overview and Triggers

Use this skill when:
- Executing Relying Party (RP) conformance test runs via the CLI (`conformance/bin/console test`).
- Diagnosing test failures, alias conflicts (`Stopping test due to alias conflict`), or unexpected remote test states on `https://www.certification.openid.net`.
- Adding or modifying test modules in `conformance/src/RpTest/`.
- Working with test plans, variants, and API communication with the remote OIDF Conformance Suite.

The test harness lives in `conformance/` and drives `facile-it/php-openid-client` directly against the official OpenID Foundation Java Conformance Suite at `https://www.certification.openid.net`.

---

## Core Architecture

```text
conformance/
├── bin/
│   └── console                 # Symfony Console entry point
├── config/
│   ├── autoload/global.php     # Service registrations and PSR-18 client with Bearer auth
│   └── container.php           # Laminas ServiceManager container
└── src/
    ├── Client/
    │   └── ConformanceApiClient.php    # REST client for OIDF Conformance APIs
    ├── Command/
    │   └── RpTest.php                  # 'test' console command
    ├── Plan/
    │   ├── PlanDefinitionInterface.php # Plan contract (slug, alias, variants, modules)
    │   ├── AbstractPlanDefinition.php
    │   └── *CertificationPlan.php      # Concrete definitions for all 13 OIDF plans
    ├── Provider/
    │   ├── ImplementationProvider.php  # Reflection extractor for --show-implementation
    │   └── PlanProvider.php            # Centralized test plan registry
    ├── Runner/
    │   ├── RpTestRunner.php            # Test executor with assertion tracking
    │   ├── RpTestResult.php            # DTO holding outcome, exceptions, and source
    │   └── RemoteInstanceVerifier.php  # Remote status verifier (ensures 0 false positives)
    └── RpTest/                         # Test module implementations
        ├── AbstractRpTest.php          # Base class managing live instance lifecycle
        └── [Categories]/               # Discovery, IdToken, UserInfo, RefreshToken, etc.
```

---

## Environment Setup & Authentication

The official hosted suite requires a registered account and an API token.

```bash
# Required: your personal API Bearer token from certification.openid.net
export CONFORMANCE_TOKEN="EBS5J7uc9GzfKClUGDZsRy5xFvaFpYqm6zOo7JcjU..."

# Optional defaults
export CONFORMANCE_ROOT="https://www.certification.openid.net"
export CONFORMANCE_RP_ID="tmv_php-openid-client"
export CONFORMANCE_REDIRECT_URI="https://rp.test/callback"
```

### Critical API Rules:
1. **Bearer Token Scope**: The Bearer token authenticates calls to `/api/*` endpoints only. It must **never** be sent to simulated OP endpoints (`/test/a/<alias>/token`, `/authorize`, `/jwks`), otherwise it will overwrite the client's own HTTP Basic credentials (`Authorization: Basic ...`) and break token requests with `Not a basic authorization header`. The HTTP client decorator in `conformance/config/autoload/global.php` handles this scoping automatically.
2. **Spring Data Pagination**: The OIDF Java suite uses Spring Data's `PaginationRequest.java`, which reads `start` (0-based offset) and `length` (page size, max 1000). Legacy query parameters like `limit` and `skip` are silently ignored and cap results at 10. To fetch all account plans in one call, always query:
   ```text
   GET /api/plan?start=0&length=1000
   ```
3. **Dynamic Plan Resolution**: Plan IDs are transient, account-specific MongoDB identifiers generated on the remote suite. The harness resolves plan IDs dynamically via `ConformanceApiClient::listPlans()` on demand and caches them in volatile memory (`$planIdCache`) for the run, requiring no local configuration files.

---

## CLI Command Reference

The test runner is driven via Symfony Console:

```bash
php conformance/bin/console test [options]
```

### Options:
- `-p, --profile[=PROFILE]`: Profile/plan slug to execute. Repeatable.
- `-t, --test-id[=TEST-ID]`: Filter by test ID or wildcard (e.g. `-t oidcc-client-test-missing-chash`, `-t rp-id_token-*`).
- `-i, --show-implementation`: Outputs the extracted PHP code of `execute()` for certification submission evidence.
- `-l, --show-remote-logs`: Fetches and prints remote execution log entries from the suite.
- `-e, --show-environment`: Prints configuration and environment parameters.
- `-k, --keep-logs`: Prevents clearing remote server logs before test execution.
- `--ignore-errors`: Continues running remaining tests after a failure without exiting early.

### Exit Code Semantics:
- Returns `0` if all executed tests pass (or are skipped via `SkippedTestException`).
- Returns `1` immediately on the first failed test unless `--ignore-errors` is set.
- Skipped modules (modules belonging to a profile's test class list but not scheduled in that specific plan variant) throw `SkippedTestException` and are counted under `Skipped: N`, never failing the run.

### Common Workflows:

```bash
# Run a single certification profile
php conformance/bin/console test -p code-basic

# Run a specific module and view its source implementation
php conformance/bin/console test -p code+id_token+token-hybrid -t rp-id_token-missing-c_hash -i

# Run multiple profiles in batch
php conformance/bin/console test -p configuration -p refresh_token

# Run with full remote error logs on failure
php conformance/bin/console test -p dynamic -l
```

---

## Operational Lessons & Invariants

### 1. Eliminating False Positives: Remote Result Verification
In negative tests (e.g. invalid signature, missing claims), relying only on local PHPUnit `try / catch` statements causes false positives. If the client fails to reject a defective token at `callback()` and proceeds to invoke `/token` or `/userinfo`:
1. The remote suite detects the illegal request and aborts the test instance with `result: FAILED`.
2. The remote suite returns an HTTP 400 response.
3. The PHP client catches that 400 as an `OAuth2Exception`.
4. A naive local assertion (`Assert::assertNotSame('', $e->getMessage())`) considers the exception a success, printing `Result: Test OK` locally while the remote dashboard is **RED**.

**The Invariant**: `RpTestRunner` always calls `RemoteInstanceVerifier::verifyInstance($instanceId)` after test execution. A test passes **if and only if** the remote instance reaches `status: FINISHED` with `result: PASSED` (or `WARNING`). If `result === 'FAILED'` or `status === 'INTERRUPTED'`, it fetches `/api/log/<instanceId>` and throws `AssertionFailedError` with the real suite error message.

### 2. Alias Hygiene and Background Wait Timers
The remote suite maps incoming OP requests to `/test/a/<alias>/` based on the currently active test instance for that alias. Contention produces:
`Stopping test due to alias conflict - before this test finished, you have started another test using the same alias.`

This is caused by:
- **Negative Tests Background Sleep**: When the client rejects an invalid token and halts, the OIDF suite enters `Status.WAITING` and runs a 5-second background sleep (`waitTimeoutSeconds = 5`) to ensure the client makes no further calls. Starting the next test within those 5 seconds causes an alias conflict and marks the sleeping test as `INTERRUPTED`.
  *Solution*: `RemoteInstanceVerifier` polls `/api/info/<instanceId>` until `status === 'FINISHED'`, cleanly releasing the alias before the next test starts.
- **Incomplete Positive Flows**: In positive tests with valid tokens, the client **must complete the full flow** by calling `getUserInfo()`. If the test stops after token verification, the suite remains in `WAITING` status awaiting the UserInfo request, causing an alias conflict when the next test begins.

### 3. Multi-Turn Key Rotation Tests
In key rotation tests like `rp-key-rotation-op-sign-key`, the test performs two authorization cycles:
- **Do NOT** call `$this->registerClient($testInfo)` a second time inside the test. Doing so invokes `ensureLiveInstance()` again, creating a second test instance on the same alias and causing an immediate alias conflict.
- **Do**: Register the second client directly against the existing live instance URL using `$this->registrationService()->register($issuer, ...)`.

### 4. OIDF Spring REST Backend Gotchas & Error Signatures
When interacting directly with the OIDF suite API, watch for these exact Spring framework behaviors:

- **HTTP 401 Unauthorized**: The Bearer token in `CONFORMANCE_TOKEN` has expired or been revoked. Re-issue an API token from `certification.openid.net/tokens.html`.
- **HTTP 400 when calling `POST /api/runner`**:
  Spring's `TestRunner.java` rejects calls carrying an unexpected JSON body (`if (testConfig != null) return BAD_REQUEST`). Do **NOT** send an HTTP body or `Content-Type: application/json` with `{}` in runner requests; query parameters alone must be used (`/api/runner?test=...&plan=...&variant=...`).
- **HTTP 400 when calling `POST /api/plan`**:
  - *"Variant 'x' has been set by user, but test plan already sets this value"*: You attempted to pass a variant parameter that the plan definition already fixes (e.g. `client_auth_type` on `oidcc-client-basic-certification-test-plan`). Only pass variant fields not owned by the plan.
  - *"TestModule requires a value for variant 'x'"*: A required variant parameter is missing (e.g. creating `oidcc-client-test-plan` without specifying `response_type` and `response_mode`).
  - Do **NOT** send `{"publish": false}` in the body; Spring's `TestPlanApi.java` calls `OIDFJSON.getString` on `publish` and crashes with HTTP 500 `UnexpectedJsonTypeException`. Send only `{"alias": alias}`.
- **HTTP 405 when calling `DELETE /api/log/{id}`**:
  Individual test logs cannot be deleted. To clear stale test runs from the dashboard, delete the parent test plan via `DELETE /api/plan/{id}` (which returns `HTTP 204 No Content`).

---

## Pre-Commit Quality Gates

Before committing changes to `conformance/`:
```bash
composer cs-check                      # PHP CS Fixer (dry-run with --allow-risky=yes)
vendor/bin/rector --dry-run            # Rector dead code & type modernization
vendor/bin/psalm --no-cache            # Psalm static analysis (must be 0 issues)
vendor/bin/phpunit                     # Unit tests (all 255 tests must pass)
```
