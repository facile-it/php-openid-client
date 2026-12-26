# OpenID Connect Relying Party Conformance Test Harness

This directory contains the automated test harness used to verify and certify `facile-it/php-openid-client` against the official OpenID Foundation Conformance Suite at **[https://www.certification.openid.net](https://www.certification.openid.net)**.

---

## Table of Contents

1. [Overview](#overview)
2. [Prerequisites and Authentication](#prerequisites-and-authentication)
3. [CLI Usage Guide](#cli-usage-guide)
4. [The `--show-implementation` Option](#the---show-implementation-option)
5. [Certification Profiles Matrix](#certification-profiles-matrix)
6. [Internal Architecture](#internal-architecture)
7. [Alias Hygiene and Conflict Prevention](#alias-hygiene-and-conflict-prevention)
8. [Creating or Modifying a Test](#creating-or-modifying-a-test)

---

## Overview

The harness executes OpenID Foundation (OIDF) certification tests by driving the remote Java conformance suite via REST APIs:
1. Calls `/api/runner` on the remote OIDF server to instantiate the scheduled test module (`testModule`) associated with the active test plan.
2. Runs the local PHP client, interacting with the simulated OpenID Provider endpoints exposed by the suite.
3. Waits for the OIDF server to complete its evaluations (including the 5-second background wait timer for negative tests).
4. Polls `/api/info/<instanceId>` to verify that the suite recorded `result: PASSED` (or `WARNING`), fetching remote logs if any failure occurred.

---

## Prerequisites and Authentication

Running tests against the official online suite requires a registered account and an API Bearer token.

### Environment Variables

| Variable | Description | Default |
|---|---|---|
| `CONFORMANCE_TOKEN` | **Required**. Bearer token obtained from your account on `certification.openid.net`. | *None* |
| `CONFORMANCE_ROOT` | Base URL of the remote OIDF conformance suite. | `https://www.certification.openid.net` |
| `CONFORMANCE_RP_ID` | Relying Party identifier used in remote logs. | `facile_php-openid-client` |
| `CONFORMANCE_PLAN_ALIAS` | *(Optional)* Overrides the plan alias to run against. | Determined by the active plan |
| `CONFORMANCE_REDIRECT_URI` | Redirect URI registered for test callbacks. | `https://rp.test/callback` |

Example setup:
```bash
export CONFORMANCE_TOKEN="eyJhbGciOi..."
```

---

## CLI Usage Guide

The harness is driven through the internal Symfony console CLI:

```bash
php conformance/bin/console test [options]
```

### Available Options

- `-p, --profile[=PROFILE]`: Selects one or more profiles/plans to execute (repeatable).  
  *Allowed values*: `code-basic`, `id_token-implicit`, `id_token+token-hybrid`, `code+id_token-hybrid`, `code+token-hybrid`, `code+id_token+token-hybrid`, `configuration`, `dynamic`, `form_post`, `client_secret_jwt`, `private_key_jwt`, `claims`, `refresh_token`.
- `-t, --test-id[=TEST-ID]`: Filters execution by test module ID or wildcard pattern (e.g. `-t oidcc-client-test-missing-chash` or `-t *chash*`).
- `-i, --show-implementation`: **Extracts and displays the clean PHP implementation of the test** (see dedicated section below).
- `-e, --show-environment`: Displays configuration variables and test environment details.
- `-l, --show-remote-logs`: Fetches and prints remote execution logs from the OIDF suite.
- `--ignore-errors`: Continues running remaining tests even if an intermediate test fails.

### Usage Examples

```bash
# Run all tests for the Basic RP certification profile
php conformance/bin/console test -p code-basic

# Run a specific test and display its source implementation for certification submission
php conformance/bin/console test -p code+id_token+token-hybrid -t rp-id_token-missing-c_hash -i

# Run only the Refresh Token Profile tests
php conformance/bin/console test -p refresh_token

# Run Configuration and Discovery tests while continuing on errors
php conformance/bin/console test -p configuration --ignore-errors
```

---

## The `--show-implementation` Option

When formally submitting certification results to the OpenID Foundation, reviewers require **source code snippets** demonstrating how the Relying Party fulfills critical protocol security checks (e.g., rejecting invalid token signatures, enforcing `c_hash` / `at_hash`, rotating signing keys, refreshing access tokens).

The `-i` / `--show-implementation` option:
1. Uses Reflection (`ImplementationProvider`) to inspect the test instance and extract the exact source code inside `execute(TestInfo $testInfo)`.
2. Normalizes indentation and trims surrounding closure scaffolding.
3. Outputs a clean, self-contained PHP snippet ready to be copied directly into the OpenID Certification submission form.

For this reason, **test `execute()` methods must remain explicit**: they should not hide essential library calls behind opaque base helpers, but clearly demonstrate:
- Authorization URI construction (`getAuthorizationUri`).
- Callback parameter extraction (`getCallbackParams`).
- ID Token and claim verification (`callback`).
- Final `/userinfo` or `/token` calls.

---

## Certification Profiles Matrix

The table below summarizes all supported profiles and their corresponding official OIDF Test Plan:

| CLI Profile (`-p`) | Official OIDF Test Plan | Response Type | Auth Type / Notes |
|---|---|:---:|---|
| **`code-basic`** | `oidcc-client-basic-certification-test-plan` | `code` | `client_secret_basic` (14 Core modules) |
| **`id_token-implicit`** | `oidcc-client-implicit-certification-test-plan` | `id_token` | `none` (11 Core Implicit modules) |
| **`id_token+token-hybrid`** | `oidcc-client-test-plan` | `id_token token` | `none` (22 modules, validates `at_hash`) |
| **`code+id_token-hybrid`** | `oidcc-client-hybrid-certification-test-plan` | `code id_token` | `client_secret_basic` (16 modules, validates `c_hash`) |
| **`code+token-hybrid`** | `oidcc-client-test-plan` | `code token` | `client_secret_basic` (21 modules) |
| **`code+id_token+token-hybrid`** | `oidcc-client-test-plan` | `code id_token token` | `client_secret_basic` (25 full hybrid modules) |
| **`configuration`** | `oidcc-client-config-certification-test-plan` | `code` | Discovery 1.0 and OP Key Rotation (6 modules) |
| **`dynamic`** | `oidcc-client-test-plan` | `code` | Dynamic Client Registration RFC 7591 (9 modules) |
| **`form_post`** | `oidcc-client-test-plan` | `code` | `response_mode=form_post` (2 modules) |
| **`client_secret_jwt`** | `oidcc-client-test-plan` | `code` | Token endpoint authentication via HMAC SHA-2 JWT |
| **`private_key_jwt`** | `oidcc-client-test-plan` | `code` | Token endpoint authentication via RSA/EC JWT with `kid` |
| **`claims`** | `oidcc-client-test-plan` | `code` | Aggregated and Distributed Claims (2 modules) |
| **`refresh_token`** | `oidcc-client-refreshtoken-test-plan` | `code` | Refresh token grant, invalid iss and sub checks (3 modules) |

---

## Internal Architecture

```text
conformance/
├── bin/
│   └── console                 # Symfony CLI entry point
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

## Alias Hygiene and Conflict Prevention

The OIDF Conformance Suite enforces single-active-test semantics per alias and will fail with:
> *"Stopping test due to alias conflict - before this test finished, you have started another test using the same alias."*

if a subsequent test begins before the prior instance has completed its lifecycle on the server.

The harness structurally prevents alias conflicts through two mechanisms:

1. **Background Wait Timer on Negative Tests**:  
   In negative tests where the client must reject an invalid token and halt (e.g. `missing-sub`, `invalid-aud`), the OIDF server starts a 5-second background timer (`waitTimeoutSeconds = 5`) to confirm the client does not make further requests.  
   `RemoteInstanceVerifier` actively polls until the instance transitions from `WAITING` to `FINISHED`, cleanly releasing the alias before starting the next test.
2. **Flow Completion on Positive Tests**:  
   In tests involving valid tokens, the test must complete the full OpenID Connect exchange by calling `getUserInfo()`:
   ```php
   if (null !== $tokenSet->getAccessToken()) {
       $userInfo = $this->userInfoService()->getUserInfo($client, $tokenSet);
       Assert::assertArrayHasKey('sub', $userInfo);
   }
   ```
   Without this call, the suite remains in `WAITING` status awaiting a UserInfo request, causing an alias conflict when the next test begins.

---

## Creating or Modifying a Test

1. **Create the test class**:  
   Extend `Facile\OpenIDClient\ConformanceTest\RpTest\AbstractRpTest` in the relevant protocol subdirectory.
2. **Declare the Test ID**:  
   Return the exact OIDF module identifier (legacy `rp-*` aliases are supported by `resolveModule` as fallbacks):
   ```php
   public function getTestId(): string
   {
       return 'oidcc-client-test-missing-chash';
   }
   ```
3. **Write an explicit `execute()` method**:  
   Keep the sequence of library calls linear and readable so `--show-implementation` produces clean certification evidence:
   ```php
   public function execute(TestInfo $testInfo): void
   {
       $client = $this->registerClient($testInfo);
       $authorizationService = $this->authorizationService();
       // ... auth uri, redirect simulation, callback verification, assertions
   }
   ```
4. **Register the class in the appropriate Plan**:  
   Add the class to the `$testClasses` array in the corresponding plan definition under `conformance/src/Plan/`.
