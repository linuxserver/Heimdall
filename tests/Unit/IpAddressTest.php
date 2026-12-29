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
            'nat64 of a private address' => ['64:ff9b::c0a8:10a'],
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
            'ietf protocols' => ['192.0.0.1'],
            'ipv4 documentation' => ['192.0.2.1'],
            'ipv4 documentation 2' => ['198.51.100.1'],
            'ipv4 documentation 3' => ['203.0.113.1'],
            'ipv4 benchmarks' => ['198.18.0.1'],
            'ipv4 benchmarks high' => ['198.19.255.255'],
            'ipv4 multicast' => ['224.0.0.1'],
            'ipv4 multicast high' => ['239.255.255.250'],
            'ipv6 site-local' => ['fec0::1'],
            'ipv6 benchmarks' => ['2001:2::1'],
            'ipv6 not for routing' => ['2001:10::1'],
            'ipv6 documentation 2' => ['3fff::1'],
            'ipv6 not given out' => ['4000::1'],
            'ipv6 not given out, low' => ['1fff:ffff::1'],
            'with an interface' => ['fe80::1%eth0'],
            'alibaba metadata' => ['100.100.100.200'],
            'alibaba metadata, ipv4-mapped' => ['::ffff:100.100.100.200'],
            'oracle classic metadata' => ['192.0.0.192'],
            'azure host' => ['168.63.129.16'],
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
            // What a DNS64 server gives for 8.8.8.8
            ['64:ff9b::808:808'],
            // Next to the refused ranges
            ['192.0.1.1'],
            ['198.17.255.255'],
            ['198.20.0.0'],
            ['223.255.255.255'],
            ['2001:1::1'],
            ['2001:db7::1'],
            ['2001:4860:4860::8888'],
            ['2003::1'],
            // Tailscale: both ends of 100.64.0.0/10
            ['100.64.0.0'],
            ['100.100.10.20'],
            ['100.127.255.255'],
            // Next to the metadata addresses
            ['100.100.100.199'],
            ['100.100.100.201'],
            ['168.63.129.15'],
            ['168.63.129.17'],
        ];
    }

    #[DataProvider('publicAddresses')]
    public function test_public_addresses_are_public(string $ip): void
    {
        $this->assertTrue(IpAddress::isPublic($ip), $ip);
    }

    public static function linkLocalAddresses(): array
    {
        return [
            'metadata' => ['169.254.169.254'],
            'first' => ['169.254.0.0'],
            'last' => ['169.254.255.255'],
            'ipv6' => ['fe80::1'],
            'ipv6 last' => ['febf:ffff::1'],
            'ipv6 with an interface' => ['fe80::1%eth0'],
            'aws metadata' => ['fd00:ec2::254'],
            'aws pod credentials' => ['fd00:ec2::23'],
            'google metadata' => ['fd20:ce::254'],
            'oracle metadata' => ['fd00:c1::a9fe:a9fe'],
            'akamai metadata' => ['fd00:a9fe:a9fe::1'],
            'scaleway metadata' => ['fd00:42::42'],
            'alibaba metadata' => ['100.100.100.200'],
            'alibaba metadata, ipv4-mapped' => ['::ffff:100.100.100.200'],
            'alibaba metadata, nat64' => ['64:ff9b::6464:64c8'],
            'oracle classic metadata' => ['192.0.0.192'],
            'azure host' => ['168.63.129.16'],
            'ipv6 metadata in full' => ['FD00:0EC2:0:0:0:0:0:0254'],
            'ipv4-mapped' => ['::ffff:169.254.169.254'],
            'ipv4-mapped hex form' => ['::ffff:a9fe:a9fe'],
            'ipv4-compatible' => ['::a9fe:a9fe'],
            'ipv4-compatible dotted' => ['::169.254.169.254'],
            'ipv4-translated' => ['::ffff:0:a9fe:a9fe'],
            'ipv4-translated dotted' => ['::ffff:0:169.254.169.254'],
            'nat64' => ['64:ff9b::a9fe:a9fe'],
            'nat64 dotted' => ['64:ff9b::169.254.169.254'],
            'local nat64' => ['64:ff9b:1::a9fe:a9fe'],
            'local nat64 of 48 bits' => ['64:ff9b:1:a9fe:a9:fe00::'],
            '6to4' => ['2002:a9fe:a9fe::1'],
            'teredo client' => ['2001:0:102:304::5601:5601'],
            'no address' => [''],
            'teredo server' => ['2001:0:a9fe:a9fe::1'],
        ];
    }

    #[DataProvider('linkLocalAddresses')]
    public function test_link_local_addresses(string $ip): void
    {
        $this->assertTrue(IpAddress::isLinkLocal($ip), $ip);
    }

    public static function otherAddresses(): array
    {
        return [
            ['127.0.0.1'],
            ['10.0.0.1'],
            ['172.17.0.2'],
            ['192.168.1.10'],
            ['169.253.255.255'],
            ['169.255.0.0'],
            ['100.100.10.20'],
            ['100.100.100.199'],
            ['100.100.100.201'],
            ['192.0.0.191'],
            ['168.63.129.17'],
            ['8.8.8.8'],
            ['::1'],
            ['fd00::1'],
            ['fd00:ec2::253'],
            ['fec0::1'],
            ['2606:4700:4700::1111'],
            ['::ffff:192.168.1.10'],
            ['64:ff9b::808:808'],
            ['2002:c0a8:10a::1'],
        ];
    }

    #[DataProvider('otherAddresses')]
    public function test_other_addresses_are_not_link_local(string $ip): void
    {
        $this->assertFalse(IpAddress::isLinkLocal($ip), $ip);
    }
}
