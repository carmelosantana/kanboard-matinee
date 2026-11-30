<?php

use Kanboard\Plugin\Matinee\Http\UnsafeUrlException;
use Kanboard\Plugin\Matinee\Http\UrlGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The suite's shared IPv4-in-IPv6 vectors (Test/fixtures/ipv4-in-ipv6-vectors.json, a byte-identical copy of
 * kanboard-plugin-ci testing/fixtures/): IPv6 literals carrying a non-public IPv4 in mapped, SIIT, compatible, 6to4,
 * Teredo and NAT64 form. Strictest reading wins: none is reachable without a target, and no IPv4 target authorises
 * one that carries an always-blocked IPv4 or that the guard matches only as itself (6to4, Teredo, compatible, the
 * non-/96 local NAT64 layouts).
 */
class Ipv4InIpv6VectorsTest extends TestCase
{
    /** Every private IPv4 range as a target, as broad as targets go. */
    private const IPV4_TARGETS = ['10.0.0.0/8', '127.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '100.64.0.0/10', '198.18.0.0/15'];

    protected function setUp(): void
    {
        defined('MATINEE_TESTING') || define('MATINEE_TESTING', true);
    }

    protected function tearDown(): void
    {
        UrlGuard::setResolverForTesting(null);
    }

    /** @return array<string, array{0:string, 1:string, 2:string}> */
    public static function vectors(): array
    {
        $data = json_decode((string) file_get_contents(__DIR__ . '/fixtures/ipv4-in-ipv6-vectors.json'), true, 8, JSON_THROW_ON_ERROR);
        $cases = [];
        foreach ($data['vectors'] as $v) {
            $cases[$v['family'] . ' ' . $v['addr']] = [$v['addr'], $v['family'], $v['class']];
        }
        return $cases;
    }

    private function refused(UrlGuard $guard, string $url): bool
    {
        try {
            $guard->check($url);
            return false;
        } catch (UnsafeUrlException) {
            return true;
        }
    }

    /** @dataProvider vectors */
    #[DataProvider('vectors')]
    public function testRefusedWithoutATarget(string $addr, string $family, string $class): void
    {
        $this->assertTrue($this->refused(new UrlGuard(), "http://[$addr]:32400"), "literal $addr ($class)");
        UrlGuard::setResolverForTesting(fn (string $host): array => $host === 'plex.lan' ? [$addr] : []);
        $this->assertTrue($this->refused(new UrlGuard(), 'http://plex.lan:32400'), "resolved $addr ($class)");
    }

    /** @dataProvider vectors */
    #[DataProvider('vectors')]
    public function testIpv4TargetsDoNotAuthoriseBlockedOrSelfMatchedForms(string $addr, string $family, string $class): void
    {
        $blockedClass = in_array($class, ['metadata', 'link-local', 'unspecified'], true);
        $selfMatched  = in_array($family, ['6to4', 'teredo', 'compat', 'nat64-local/48', 'nat64-local/56', 'nat64-local/64'], true);
        if (! $blockedClass && ! $selfMatched) {
            $this->assertTrue(true, 'an IPv4 target may authorise this translated form');
            return;
        }
        UrlGuard::setResolverForTesting(fn (string $host): array => $host === 'plex.lan' ? [$addr] : []);
        $this->assertTrue($this->refused(new UrlGuard([], self::IPV4_TARGETS), 'http://plex.lan:32400'), "$addr ($family, $class)");
    }
}
