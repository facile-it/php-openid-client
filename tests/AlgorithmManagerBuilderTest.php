<?php

declare(strict_types=1);

namespace Facile\OpenIDClientTest;

use Facile\OpenIDClient\AlgorithmManagerBuilder;
use Jose\Component\Core\Exception\UnsupportedAlgorithmException;

class AlgorithmManagerBuilderTest extends TestCase
{
    /**
     * Regression test for `None` being part of the default algorithm manager.
     *
     * RFC 8725 §3.2 (Use Appropriate Algorithms): "JWT libraries SHOULD NOT
     * generate JWTs using 'none' unless explicitly requested to do so by the
     * caller." The default manager built by AlgorithmManagerBuilder is used
     * to sign client assertions (PrivateKeyJwt) and request objects
     * (RequestObjectFactory); including `None` lets a client whose key or
     * metadata carries `alg: none` produce an unsigned assertion silently.
     * The explicit opt-in paths (RequestObjectFactory with
     * `request_object_signing_alg => 'none'`, AggregateParser/DistributedParser
     * with `allowUnsecuredClaimSources`) keep working because they do not
     * rely on the manager for the unsecured case.
     */
    public function testDefaultManagerExcludesNoneAlgorithm(): void
    {
        $this->expectException(UnsupportedAlgorithmException::class);

        (new AlgorithmManagerBuilder())->build()->get('none');
    }

    /**
     * Guard test: the standard signature algorithms must remain available in
     * the default manager.
     */
    public function testDefaultManagerContainsStandardSignatureAlgorithms(): void
    {
        $manager = (new AlgorithmManagerBuilder())->build();

        self::assertNotNull($manager->get('RS256'));
        self::assertNotNull($manager->get('ES256'));
        self::assertNotNull($manager->get('Ed25519'));
    }
}
