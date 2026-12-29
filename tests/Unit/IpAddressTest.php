<?php

namespace Tests\Unit;

use App\Helpers\IpAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class IpAddressTest extends TestCase
{
    public static function privateAddresses(): array
    {
        return [
            'loopback' => ['127.0.0.1'],
            'loopback high' => ['127.255.255.254'],
            'rfc1918 10/8' => ['10.0.0.1'],
            'rfc1918 172.16/12' => ['172.16.5.5'],
            'rfc1918 192.168/16' => ['192.168.1.10'],
            'link-local metadata' => ['169.254.169.254'],
            'unspecified' => ['0.0.0.0'],
            'ipv6 loopback' => ['::1'],
            'ipv6 unspecified' => ['::'],
            'ipv6 link-local' => ['fe80::1'],
            'ipv6 ula' => ['fd00::1'],
            'ipv4-mapped loopback' => ['::ffff:127.0.0.1'],
            'ipv4-mapped rfc1918' => ['::ffff:192.168.0.1'],
            'ipv4-mapped hex form' => ['::ffff:7f00:1'],
            'ipv4-mapped in full' => ['0:0:0:0:0:FFFF:7F00:0001'],
            'ipv4-compatible' => ['::7f00:1'],
            'ipv4-compatible dotted' => ['::127.0.0.1'],
            'ipv4-translated' => ['::ffff:0:7f00:1'],
            'ipv4-translated dotted' => ['::ffff:0:127.0.0.1'],
            'nat64' => ['64:ff9b::7f00:1'],
            'nat64 dotted' => ['64:ff9b::127.0.0.1'],
            'nat64 in full' => ['0064:FF9B:0:0:0:0:7F00:0001'],
            'nat64 of a public address' => ['64:ff9b::808:808'],
            'local nat64' => ['64:ff9b:1::7f00:1'],
            'local nat64 high' => ['64:ff9b:1:ffff::1'],
            '6to4' => ['2002:7f00:1::1'],
            '6to4 dotted' => ['2002:7f00:1::0.0.0.1'],
            'teredo' => ['2001::1'],
            'teredo in full' => ['2001:0:1:2:3:4:5:6'],
            'discard-only' => ['100::1'],
            'documentation' => ['2001:db8::1'],
            'multicast' => ['ff02::1'],
            'multicast high' => ['ffff::1'],
            'with an interface' => ['fe80::1%eth0'],
            'not an ip' => ['localhost'],
            'empty' => [''],
        ];
    }

    #[DataProvider('privateAddresses')]
    public function test_private_and_reserved_addresses_are_not_public(string $ip): void
    {
        $this->assertFalse(IpAddress::isPublic($ip), $ip);
    }

    public static function publicAddresses(): array
    {
        return [
            ['8.8.8.8'],
            ['93.184.216.34'],
            ['2606:4700:4700::1111'],
            ['::ffff:8.8.8.8'],
            // Next to the refused ranges
            ['2001:1::1'],
            ['2001:db7::1'],
            ['2001:4860:4860::8888'],
            ['2003::1'],
            // Tailscale: both ends of 100.64.0.0/10
            ['100.64.0.0'],
            ['100.100.10.20'],
            ['100.127.255.255'],
        ];
    }

    #[DataProvider('publicAddresses')]
    public function test_public_addresses_are_public(string $ip): void
    {
        $this->assertTrue(IpAddress::isPublic($ip), $ip);
    }
}
