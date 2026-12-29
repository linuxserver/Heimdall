<?php

namespace Tests\Unit;

use App\Helpers\HostResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class HostResolverTest extends TestCase
{
    public static function hosts(): array
    {
        return [
            'dotted' => ['169.254.169.254', '169.254.169.254'],
            'one number' => ['2852039166', '169.254.169.254'],
            'two numbers' => ['169.16689662', '169.254.169.254'],
            'three numbers' => ['169.254.43518', '169.254.169.254'],
            'hexadecimal' => ['0xA9FEA9FE', '169.254.169.254'],
            'octal' => ['0251.0376.0251.0376', '169.254.169.254'],
            'mixed' => ['0xa9.0376.43518', '169.254.169.254'],
            'short' => ['127.1', '127.0.0.1'],
            'zero' => ['0', '0.0.0.0'],
            'last' => ['4294967295', '255.255.255.255'],
            'ipv6' => ['fe80::1', 'fe80::1'],
            'too large' => ['4294967296', null],
            'far too large' => ['99999999999999999999999', null],
            'part too large' => ['256.1.1.1', null],
            'last part too large' => ['1.1.1.256', null],
            'not octal' => ['08.1.1.1', null],
            'five numbers' => ['1.1.1.1.1', null],
            'final dot' => ['127.0.0.1.', null],
            'final newline' => ["127.0.0.1\n", null],
            'name' => ['nas', null],
            'name with a number' => ['1.example.com', null],
            'hexadecimal letters' => ['beef', null],
            'empty' => ['', null],
        ];
    }

    #[DataProvider('hosts')]
    public function test_a_host_that_is_an_address(string $host, ?string $address): void
    {
        $this->assertSame($address, HostResolver::address($host));
    }

    public function test_an_address_is_its_own_answer(): void
    {
        $this->assertSame(['169.254.169.254'], (new HostResolver())->resolve('2852039166'));
        $this->assertSame(['fd00::1'], (new HostResolver())->resolve('fd00::1'));
    }

    public function test_a_name_from_the_hosts_file_is_found(): void
    {
        $this->assertContains('127.0.0.1', (new HostResolver())->resolve('localhost'));
        $this->assertSame([], (new HostResolver())->resolve('no-such-host.invalid'));
    }
}
