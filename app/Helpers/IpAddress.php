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
     * Ranges that are not public, although filter_var() says so. Neither are
     * those of embeddedIpv4().
     */
    private const NOT_PUBLIC = [
        '192.0.0.0/24', // IETF protocols
        '192.0.2.0/24', // documentation
        '198.18.0.0/15', // benchmarks
        '198.51.100.0/24', // documentation
        '203.0.113.0/24', // documentation
        '224.0.0.0/4', // multicast
        '2001:2::/48', // benchmarks
        '2001:10::/28', // not for routing
        '2001:db8::/32', // documentation
        '3fff::/20', // documentation
    ];

    /**
     * All public IPv6 addresses given out so far are in this range.
     */
    private const PUBLIC_IPV6 = '2000::/3';

    /**
     * Link-local addresses, which include the metadata service of most clouds,
     * and the ones that clouds have elsewhere, as their documentation says.
     */
    private const LINK_LOCAL = [
        '169.254.0.0/16',
        'fe80::/10',
        'fd00:ec2::254', // AWS
        'fd00:ec2::23', // AWS, credentials of EKS pods
        'fd20:ce::254', // Google Cloud
        'fd00:c1::a9fe:a9fe', // Oracle Cloud
        '192.0.0.192', // Oracle Cloud, Compute Classic
        'fd00:a9fe:a9fe::1', // Akamai (Linode)
        'fd00:42::42', // Scaleway
        // Alibaba Cloud. Within the range of Tailscale, which never gives this
        // address to a device.
        '100.100.100.200',
        // Azure. Also its DNS server and the source of health probes, but not
        // a place where an app or a website runs.
        '168.63.129.16',
    ];

    /**
     * True when the address is neither private (RFC 1918, ULA) nor reserved
     * (loopback, link-local, unspecified, ...). IPv4-mapped IPv6 addresses
     * are checked as their embedded IPv4 address. So are those of NAT64: on a
     * network without IPv4, the DNS server gives each host that has no IPv6
     * address one of these.
     *
     * 100.64.0.0/10 counts as public, except for a metadata address in it:
     * Tailscale uses it, and people look up their own services there.
     */
    public static function isPublic(string $ip): bool
    {
        $ip = self::normalize($ip);
        if (IpUtils::checkIp($ip, ['::ffff:0:0/96', self::NAT64])) {
            $ip = inet_ntop(substr(inet_pton($ip), 12));
        }

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false
            && (! str_contains($ip, ':') || IpUtils::checkIp($ip, self::PUBLIC_IPV6))
            && self::embeddedIpv4($ip) === []
            && ! self::isLinkLocal($ip)
            && ! IpUtils::checkIp($ip, self::NOT_PUBLIC);
    }

    /**
     * True for a link-local address and for that of a cloud's metadata
     * service, also when an IPv6 address stands for one. True as well for
     * text that is no address, about which nothing can be said.
     */
    public static function isLinkLocal(string $ip): bool
    {
        // A link-local address may name its network interface (fe80::1%eth0)
        $ip = self::normalize(explode('%', $ip, 2)[0]);

        return $ip === '' || array_any(
            [$ip, ...self::embeddedIpv4($ip)],
            fn (string $address) => IpUtils::checkIp($address, self::LINK_LOCAL)
        );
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
