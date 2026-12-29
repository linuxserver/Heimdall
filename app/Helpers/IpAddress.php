<?php

namespace App\Helpers;

use Symfony\Component\HttpFoundation\IpUtils;

/**
 * What kind of network an IP address belongs to.
 *
 * IPv6 has several ranges whose addresses stand for an IPv4 address. A gateway
 * on the network may pass a request to one of them on to that IPv4 address.
 */
class IpAddress
{
    private const NAT64 = '64:ff9b::/96';

    /**
     * Ranges that are not public, although filter_var() says so.
     */
    private const NOT_PUBLIC = [
        '::/96', // IPv4-compatible
        self::NAT64,
        '64:ff9b:1::/48', // NAT64 of the local network
        '::ffff:0:0:0/96', // IPv4-translated
        '2002::/16', // 6to4
        '2001::/32', // Teredo
        '100::/64', // discard-only
        '2001:db8::/32', // documentation
        'ff00::/8', // multicast
    ];

    /**
     * Link-local addresses, which include the metadata service of most clouds,
     * and the one of AWS that is not link-local.
     */
    private const LINK_LOCAL = ['169.254.0.0/16', 'fe80::/10', 'fd00:ec2::254'];

    /**
     * True when the address is neither private (RFC 1918, ULA) nor reserved
     * (loopback, link-local, unspecified, ...). IPv4-mapped IPv6 addresses
     * are checked as their embedded IPv4 address.
     *
     * 100.64.0.0/10 counts as public: Tailscale uses it, and people look up
     * their own services there.
     */
    public static function isPublic(string $ip): bool
    {
        $ip = self::normalize($ip);
        if (IpUtils::checkIp($ip, '::ffff:0:0/96')) {
            $ip = inet_ntop(substr(inet_pton($ip), 12));
        }

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false
            && ! IpUtils::checkIp($ip, self::NOT_PUBLIC);
    }

    /**
     * True for a link-local address and for that of a cloud's metadata
     * service, also when an IPv6 address stands for one.
     */
    public static function isLinkLocal(string $ip): bool
    {
        // A link-local address may name its network interface (fe80::1%eth0)
        $ip = self::normalize(explode('%', $ip, 2)[0]);

        foreach ([$ip, ...self::embeddedIpv4($ip)] as $address) {
            if (IpUtils::checkIp($address, self::LINK_LOCAL)) {
                return true;
            }
        }

        return false;
    }

    /**
     * True for an address that a DNS64 resolver makes up for a name that only
     * has an IPv4 address.
     */
    public static function isNat64(string $ip): bool
    {
        return IpUtils::checkIp(self::normalize($ip), self::NAT64);
    }

    /**
     * The usual way to write an address, or '' when it is not one. filter_var()
     * does not know an address such as 64:ff9b::127.0.0.1.
     */
    private static function normalize(string $ip): string
    {
        $packed = @inet_pton($ip);

        return $packed === false ? '' : inet_ntop($packed);
    }

    /**
     * The IPv4 addresses an IPv6 address may stand for.
     *
     * @return string[]
     */
    private static function embeddedIpv4(string $ip): array
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
            return [];
        }

        $packed = inet_pton($ip);
        $last = substr($packed, 12);

        return array_map(inet_ntop(...), match (true) {
            // IPv4-compatible, IPv4-mapped, IPv4-translated and NAT64
            IpUtils::checkIp($ip, ['::/96', '::ffff:0:0/96', '::ffff:0:0:0/96', self::NAT64]) => [$last],
            // A prefix of 48 bits leaves out byte 8 (RFC 6052); one of 96 bits
            // may be used within it as well
            IpUtils::checkIp($ip, '64:ff9b:1::/48') => [substr($packed, 6, 2) . substr($packed, 9, 2), $last],
            // 6to4
            IpUtils::checkIp($ip, '2002::/16') => [substr($packed, 2, 4)],
            // Teredo: the server, and the client with all bits inverted
            IpUtils::checkIp($ip, '2001::/32') => [substr($packed, 4, 4), ~$last],
            default => [],
        });
    }
}
