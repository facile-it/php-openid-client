<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest;

use function rtrim;
use function str_replace;

class TestInfo
{
    public const PROFILE_BASIC_CODE = 'code-basic';

    public const PROFILE_IMPLICIT_IDTOKEN = 'id_token-implicit';

    public const PROFILE_IMPLICIT_IDTOKEN_TOKEN = 'id_token+token-hybrid';

    public const PROFILE_HYBRID_CODE_IDTOKEN = 'code+id_token-hybrid';

    public const PROFILE_HYBRID_CODE_IDTOKEN_TOKEN = 'code+id_token+token-hybrid';

    public const PROFILE_HYBRID_CODE_TOKEN = 'code+token-hybrid';

    public const PROFILE_CONFIGURATION = 'configuration';

    public const PROFILE_DYNAMIC = 'dynamic';

    public const PROFILE_FORM_POST = 'form_post';

    public const PROFILE_CLIENT_SECRET_JWT = 'client_secret_jwt';

    public const PROFILE_PRIVATE_KEY_JWT = 'private_key_jwt';

    public const PROFILE_IDTOKEN_HS256 = 'id_token-hs256';

    public const PROFILE_IDTOKEN_ES256 = 'id_token-es256';

    public const PROFILE_IDTOKEN_SIGENC = 'id_token-sig+enc';

    public const PROFILE_USERINFO_SIG = 'userinfo-sig';

    public const PROFILE_USERINFO_ENC = 'userinfo-enc';

    public const PROFILE_CLAIMS = 'claims';

    public const PROFILE_REFRESH_TOKEN = 'refresh_token';

    private readonly string $root;

    public function __construct(
        private readonly string $profile,
        private readonly string $responseType = 'code',
        private readonly string $rpId = 'facile_php-openid-client',
        string $root = 'https://www.certification.openid.net',
        private readonly string $planAlias = 'php-openid-client-basic',
    ) {
        $this->root = rtrim($root, '/');
    }

    public function getProfile(): string
    {
        return $this->profile;
    }

    public function getResponseType(): string
    {
        return $this->responseType;
    }

    public function getRpId(): string
    {
        return $this->rpId . '.' . str_replace(' ', '_', $this->getResponseType());
    }

    public function getRoot(): string
    {
        return $this->root;
    }

    public function getRpUri(): string
    {
        return $this->getRoot() . '/' . $this->getRpId();
    }

    public function getRpLogsUri(): string
    {
        return $this->getRoot() . '/log/' . $this->getRpId();
    }

    /**
     * Discovery document of the suite's OP instance for the current plan.
     * The local suite exposes it under /test/a/<plan alias>/.
     */
    public function getDiscoveryUrl(): string
    {
        return $this->root . '/test/a/' . $this->planAlias . '/.well-known/openid-configuration';
    }

    public function getPlanAlias(): string
    {
        return $this->planAlias;
    }
}
