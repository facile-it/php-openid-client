---
name: oidc-certification-evidence
description: Use when preparing OpenID Foundation (OIDF) Relying Party certification submissions, auditing OIDC Core spec compliance, understanding variant applicability, or authoring test implementations for --show-implementation evidence.
version: 1.0.0
metadata:
  tags: [openid, certification, conformance, oidc-spec, evidence]
---

# OIDC Certification Profiles & Implementation Evidence

## Overview and Triggers

Use this skill when:
- Preparing formal certification submissions for the OpenID Foundation (OIDF).
- Using or verifying the `--show-implementation` (`-i`) CLI option to generate clean code snippets for certification reviewers.
- Designing or reviewing test classes in `conformance/src/RpTest/` to ensure they comply with OpenID Connect Core 1.0 specifications.
- Checking protocol variant rules (e.g. why a test applies to `code id_token` but fails or is forbidden on `code` or `id_token`).

---

## OIDF Certification Hierarchy: Profiles vs Plans vs Variants

Understanding how the OpenID Foundation models certification is critical to avoiding misconfiguration:

```text
1. Certification Profile (The official badge: e.g. "Basic RP", "Hybrid RP", "Config RP")
   │
   └── 2. Test Plan (The official suite plan on certification.openid.net)
         │
         ├── Plan Variants (Global or flow-level protocol settings)
         │
         └── 3. Test Modules (Atomic verification units, e.g. missing-sub, missing-chash)
               └── Variant Applicability (Constraints defined in testModulesWithVariants())
```

### The Invariant: Tests Do Not Apply to All Variants Indiscriminately
A common misconception is that all test modules apply to all variants. In OpenID Connect Core 1.0, test modules have strict protocol applicability constraints:

1. **`oidcc-client-test-missing-chash` (`c_hash` verification)**:
   - **Spec Rule (OIDC Core §3.3.2.11)**: The `c_hash` claim binds the authorization code to the ID token issued by the Authorization Endpoint. It is **REQUIRED** when `code` is issued together with an `id_token` (response types `code id_token` and `code id_token token`).
   - **Applicability**: Valid **only** in Hybrid flows. It does not exist and cannot run on `code` alone or on `id_token` alone.
2. **`oidcc-client-test-missing-athash` (`at_hash` verification)**:
   - **Spec Rule (OIDC Core §3.2.2.9)**: The `at_hash` claim binds the access token to the ID token in the front channel. It is **REQUIRED** whenever an `access_token` is issued from the Authorization Endpoint (`id_token token` and `code id_token token`).
   - **Applicability**: Does not apply where no access token is delivered via the browser (`id_token`, `code id_token`).
3. **`oidcc-client-test-idtoken-sig-none` (`alg: none`)**:
   - **Spec Rule (OIDC Core §3.1.3.7)**: Unsigned tokens are forbidden if tokens are delivered via the front channel.
   - **Applicability**: The OIDF suite permits testing `alg: none` **exclusively** with `response_type=code`. The suite rejects `alg: none` on implicit and hybrid flows.
4. **Token Endpoint Authentication Tests (e.g., `client_secret_basic`, `private_key_jwt`)**:
   - In pure implicit flow (`response_type=id_token`), there is no token endpoint call. Attempting to run token endpoint authentication tests on that profile is invalid.
5. **Client Registration Auth Method for Implicit Clients**:
   - In implicit flows (`id_token` and `id_token token`), the client has no client secret. Dynamic client registration MUST specify `token_endpoint_auth_method: 'none'`. Supplying `client_secret_basic` fails with `EnsureTokenEndPointAuthMethodIsNone`.
   - Furthermore, public clients without a secret do not receive `client_secret_expires_at` from DCR. In `rp-registration-dynamic`, assert `client_secret_expires_at` conditionally (`if (array_key_exists('client_secret', $metadata))`).

---

## Certification Profiles Matrix

Every profile in `conformance/` maps 1:1 to an official OIDF Test Plan:

| CLI Profile (`-p`) | Official OIDF Test Plan | Response Type | Notes & Security Requirements |
|---|---|:---:|---|
| **`code-basic`** | `oidcc-client-basic-certification-test-plan` | `code` | 14 Core modules: iss, sub, aud, iat, rs256, none, nonce, claims, userinfo |
| **`id_token-implicit`** | `oidcc-client-implicit-certification-test-plan` | `id_token` | 11 Core Implicit modules; auth method `none` |
| **`id_token+token-hybrid`** | `oidcc-client-test-plan` | `id_token token` | 22 modules; validates `at_hash` presence and correctness |
| **`code+id_token-hybrid`** | `oidcc-client-hybrid-certification-test-plan` | `code id_token` | 16 modules; validates `c_hash` presence and correctness |
| **`code+token-hybrid`** | `oidcc-client-test-plan` | `code token` | 21 modules |
| **`code+id_token+token-hybrid`** | `oidcc-client-test-plan` | `code id_token token` | 25 modules; full hybrid flow with both `c_hash` and `at_hash` |
| **`configuration`** | `oidcc-client-config-certification-test-plan` | `code` | Discovery 1.0, JWKS URI, Issuer Mismatch, and OP Key Rotation (6 modules) |
| **`dynamic`** | `oidcc-client-test-plan` | `code` | RFC 7591 Dynamic Client Registration (9 modules) |
| **`form_post`** | `oidcc-client-test-plan` | `code` | OAuth 2.0 Form Post Response Mode & error handling (2 modules) |
| **`client_secret_jwt`** | `oidcc-client-test-plan` | `code` | Symmetric HMAC SHA-2 JWT client authentication at token endpoint |
| **`private_key_jwt`** | `oidcc-client-test-plan` | `code` | Asymmetric RSA/EC JWT client authentication; **MUST include `'kid'` in JWS protected header** |
| **`claims`** | `oidcc-client-test-plan` | `code` | OIDC Core §5.6 Aggregated & Distributed claims; unsigned claim source handling |
| **`refresh_token`** | `oidcc-client-refreshtoken-test-plan` | `code` | Refresh token grant, invalid iss rejection, and §12.2 `sub` match verification |

---

## Authoring Tests for `--show-implementation` Evidence

When submitting an OpenID Connect Relying Party for official certification, OpenID Foundation reviewers do not review internal library abstractions; they inspect **exact source code snippets** demonstrating how your client handles protocol security checks.

### How `--show-implementation` Works
1. `conformance/src/Command/RpTest.php` invokes `ImplementationProvider::getCallableCode($test->execute(...))`.
2. `ImplementationProvider` uses PHP Reflection to inspect the test instance, reads the exact lines of `execute(TestInfo $testInfo)`, strips method scaffolding and standardizes indentation.
3. The resulting snippet is printed directly to stdout, ready for submission.

### The Authoring Rule: Explicit, Self-Contained Test Bodies
**Never hide critical protocol steps inside opaque helper methods.** A certification reviewer needs to see the exact sequence of library calls.

Every test `execute()` method should be self-contained:
1. Client registration / configuration.
2. Building authorization redirect URI with required parameters (`nonce`, `state`, `scope`, etc.).
3. Simulating authorization redirect callback (`simulateAuthRedirect`).
4. Parameter extraction and token validation (`callback`).
5. Assertions confirming security checks or negative rejection.
6. Flow completion with UserInfo retrieval where applicable.

---

## Canonical Implementation Snippets for OIDF Reviewers

### 1. Hybrid Flow: Enforcing Mandatory `c_hash` (OIDC Core §3.3.2.11)
```php
$client = $this->registerClient($testInfo);
$authorizationService = $this->authorizationService();

$authSession = AuthSession::fromArray([
    'nonce' => base64url_encode(random_bytes(32)),
]);

$uri = $authorizationService->getAuthorizationUri($client, [
    'response_type' => $testInfo->getResponseType(),
    'nonce' => $authSession->getNonce(),
]);

$serverRequest = $this->simulateAuthRedirect($uri);
$params = $authorizationService->getCallbackParams($serverRequest, $client);

try {
    $authorizationService->callback($client, $params, null, $authSession);
    throw new AssertionFailedError('No assertion');
} catch (Throwable $e) {
    // The library rejects the id_token before calling /token when c_hash is missing
    Assert::assertNotSame('', $e->getMessage());
}
```

### 2. Authorization Code Flow with UserInfo
```php
$client = $this->registerClient($testInfo);
$authorizationService = $this->authorizationService();

$uri = $authorizationService->getAuthorizationUri($client, [
    'response_type' => $testInfo->getResponseType(),
]);

$serverRequest = $this->simulateAuthRedirect($uri);
$params = $authorizationService->getCallbackParams($serverRequest, $client);

Assert::assertArrayHasKey('code', $params);

$tokenSet = $authorizationService->callback($client, $params);
Assert::assertNotNull($tokenSet->getAccessToken());

$userInfo = $this->userInfoService()->getUserInfo($client, $tokenSet);
Assert::assertArrayHasKey('sub', $userInfo);
```

### 3. Asymmetric Private Key JWT Authentication (`private_key_jwt`)
```php
$jwk = JWKFactory::createRSAKey(2_048, ['use' => 'sig', 'alg' => 'RS256', 'kid' => 'client-key-1']);
$jwks = new JWKSet([$jwk]);
$publicJwks = new JWKSet([$jwk->toPublic()]);

$client = $this->registerClient($testInfo, [
    'token_endpoint_auth_method' => 'private_key_jwt',
    'jwks' => json_decode(json_encode($publicJwks), true),
], $jwks);

$authorizationService = $this->authorizationService();
$uri = $authorizationService->getAuthorizationUri($client, [
    'response_type' => $testInfo->getResponseType(),
    'nonce' => base64url_encode(random_bytes(32)),
]);

$serverRequest = $this->simulateAuthRedirect($uri);
$params = $authorizationService->getCallbackParams($serverRequest, $client);

// The client signs the assertion using private_key_jwt, sending 'kid' in JWS header
$tokenSet = $authorizationService->callback($client, $params);
Assert::assertNotNull($tokenSet->getIdToken());
```

### 4. Token Refresh and Sub Matching (OIDC Core §12.2)
```php
$client = $this->registerClient($testInfo);
$authorizationService = $this->authorizationService();

$authSession = AuthSession::fromArray([
    'nonce' => base64url_encode(random_bytes(32)),
]);
$uri = $authorizationService->getAuthorizationUri($client, [
    'scope' => 'openid offline_access',
    'response_type' => $testInfo->getResponseType(),
    'nonce' => $authSession->getNonce(),
]);

$serverRequest = $this->simulateAuthRedirect($uri);
$params = $authorizationService->getCallbackParams($serverRequest, $client);
$tokenSet = $authorizationService->callback($client, $params, null, $authSession);

$refreshToken = $tokenSet->getRefreshToken();
Assert::assertNotNull($refreshToken);

$refreshed = $authorizationService->refresh($client, $refreshToken);

// OIDC Core §12.2: sub in refresh response id_token MUST match the original id_token sub
if (($refreshed->claims()['sub'] ?? null) !== ($tokenSet->claims()['sub'] ?? null)) {
    throw new InvalidArgumentException('Sub mismatch in refresh response');
}
```

### 5. OpenID Connect Discovery 1.0 & WebFinger Verification Rules
The official OIDF suite tests Discovery via three dedicated modules:
- **`oidcc-client-test-discovery-webfinger-acct`**: Queries `/.well-known/webfinger?resource=acct:<alias>.oidcc-client-test-discovery-webfinger-acct@<host>`. The client must follow the `href` link in the WebFinger response to fetch `.well-known/openid-configuration`.
- **`oidcc-client-test-discovery-webfinger-url`**: Queries `/.well-known/webfinger?resource=https://<host>/<alias>/oidcc-client-test-discovery-webfinger-url`.
- **`oidcc-client-test-discovery-issuer-mismatch`**: The OP deliberately returns a configuration document whose `issuer` claim does not match the issuer discovered via WebFinger. **Spec Rule (OIDC Discovery 1.0 §4.3)**: The client's `WebFingerProvider` MUST detect the mismatch and abort immediately. Calling `/authorize` fails the test. In tests, assert that discovery throws an exception:
  ```php
  try {
      $this->issuerBuilder()->build($webfingerResource);
      throw new AssertionFailedError('Expected discovery to fail on issuer mismatch');
  } catch (Throwable $e) {
      Assert::assertNotInstanceOf(AssertionFailedError::class, $e);
  }
  ```

---

## OIDC Protocol Pitfalls in Client Libraries

1. **JOSE ClaimChecker vs Mandatory Claims**:
   `ClaimCheckerManager` in JWT libraries (including `web-token/jwt-library`) only runs a registered checker (such as `CHashChecker` or `AtHashChecker`) if the claim is **already present** in the token payload. If a required claim is missing, the checker is silently bypassed. Therefore, client libraries must explicitly enforce presence checks (`assertCHashPresent`, `assertAtHashPresent`) when protocol conditions dictate they are mandatory.
2. **Asymmetric Assertions Require `'kid'`**:
   In `private_key_jwt`, RFC 7515 §4.1.4 and OIDC Core §9 require the JWS protected header to carry the `'kid'` identifying which public key in the client's registered JWK Set verifies the signature. Omitting `'kid'` causes the suite condition `kid value in JWT header is missing/null/empty` to fail.
3. **Unsecured Claim Sources (`alg: none`) in Aggregated Claims**:
   The OIDF Conformance Suite signs aggregated claims JWTs with `alg: none`. In `facile-it/php-openid-client`, `AggregateParser` must be instantiated with `allowUnsecuredClaimSources: true` to prevent rejection by `AbstractClaims`.
4. **RFC 9864 Edwards Curve Cryptography (`Ed25519` vs Deprecated `EdDSA`)**:
   RFC 9864 section 4.1.2 formally deprecates the polymorphic algorithm identifier `"EdDSA"` because it failed to specify the underlying curve. It replaces it with fully-specified algorithm identifiers: `"Ed25519"` and `"Ed448"`.
   In `facile-it/php-openid-client`, `AlgorithmManagerBuilder` registers `Algorithm\Ed25519::class` and `Algorithm\Ed448::class`.
   **Rule**: Never reintroduce deprecated `Algorithm\EdDSA::class` into `src/AlgorithmManagerBuilder.php`. When verifying available algorithms in tests, assert `self::assertNotNull($manager->get('Ed25519'))`.
5. **Signature Negative Test Coverage**:
   The OIDF suite tests signature validation negatively via `oidcc-client-test-invalid-sig-rs256`, `oidcc-client-test-invalid-sig-es256`, and `oidcc-client-test-invalid-sig-hs256`. The client MUST reject tokens with invalid signatures, throwing an implementation of `InvalidTokenExceptionInterface`. Positive tests on the official suite are executed using RS256 keys published by the simulated OP.

---

## Procedural Guide for OpenID Foundation Certification Submission

1. **Clean Test Plan Execution**:
   - Ensure all modules in the target certification plan are 100% green (`status: FINISHED`, `result: PASSED`).
   - Gray (pending) or red (failed) boxes disqualify the submission.
2. **Make Test Plans Public**:
   - Plans are created private by default. Before submitting, publish the test plan so OIDF certification reviewers can view the test logs, or share the direct plan and log URLs.
3. **Generate Source Code Evidence via `--show-implementation`**:
   - For each required protocol assertion (signature checks, claim validation, c_hash, at_hash, nonce, key rotation), run:
     ```bash
     php conformance/bin/console test -p <profile> -t <test-id> -i
     ```
   - Copy the clean printed snippet into the OIDF Conformance Statement form.
4. **Submit Conformance Statement & Agreement**:
   - Submit the application at `https://openid.net/certification/`.
   - Provide software identifier: `facile-it/php-openid-client`.
   - Sign the OpenID Foundation Certification of Conformance agreement.
