<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest\Plan;

use Facile\OpenIDClient\ConformanceTest\RpTest;

final class FormPostPlan extends AbstractPlanDefinition
{
    public function __construct()
    {
        parent::__construct(
            slug: 'form_post',
            planName: 'oidcc-client-test-plan',
            defaultAlias: 'php-openid-client-form-post',
            responseType: 'code',
            variant: [
                'client_registration' => 'dynamic_client',
                'request_type' => 'plain_http_request',
                'client_auth_type' => 'client_secret_basic',
                'response_type' => 'code',
                'response_mode' => 'form_post',
            ],
            testClasses: [
                RpTest\ResponseTypeAndResponseMode\RPResponseModeFormPostTest::class,
                RpTest\ResponseTypeAndResponseMode\RPResponseModeFormPostErrorTest::class,
            ],
        );
    }
}
