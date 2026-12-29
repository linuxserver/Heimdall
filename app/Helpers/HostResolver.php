<?php

namespace App\Helpers;

/**
 * Looks up the addresses of a host.
 */
class HostResolver
{
    /**
     * All IPv4 and IPv6 addresses of a host. Empty when there are none.
     *
     * @param string $host without the brackets of an IPv6 address
     * @return string[]
     */
    public function resolve(string $host): array
    {
        $address = self::address($host);
        if ($address !== null) {
            return [$address];
        }

        // The system's own lookup, which also knows /etc/hosts. It has no
        // counterpart for IPv6 in PHP.
        $ips = @gethostbynamel($host) ?: [];
        foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) {
            $ips[] = $record['ipv6'];
        }

        return array_values(array_unique($ips));
    }

    /**
     * The address, for a host that is one and not a name. cURL and most
     * systems read an IPv4 address in other forms too, such as 127.1 and
     * 0x7f000001: one to four numbers, the last of which fills the rest.
     */
    public static function address(string $host): ?string
    {
        if (str_contains($host, ':')) {
            return $host;
        }

        $number = '(0x[0-9a-f]+|0[0-7]*|[1-9]\d*)';
        if (preg_match("/^{$number}(\.{$number}){0,3}$/iD", $host) !== 1) {
            return null;
        }

        $numbers = array_map(fn ($number) => intval($number, 0), explode('.', $host));
        $address = array_pop($numbers);
        if ($address >= 256 ** (4 - count($numbers)) || max([0, ...$numbers]) > 255) {
            return null;
        }

        foreach ($numbers as $i => $number) {
            $address += $number << (24 - 8 * $i);
        }

        return long2ip($address);
    }

    /**
     * Entries for CURLOPT_RESOLVE, which make cURL connect to these addresses
     * instead of looking the host up. There are none for a host that is an
     * address: cURL has nothing to look up, and before 8.13 it cannot read an
     * entry for an IPv6 address. Some versions look a name with a final dot up
     * without it, so such a name gets an entry for each form.
     *
     * @param string[] $ips
     * @return string[]
     */
    public static function curlEntries(string $host, int $port, array $ips): array
    {
        if (self::address($host) !== null) {
            return [];
        }

        $addresses = implode(',', array_map(self::bracket(...), $ips));

        return array_map(
            fn (string $name) => sprintf('%s:%d:%s', $name, $port, $addresses),
            array_values(array_unique([$host, rtrim($host, '.')]))
        );
    }

    /**
     * An IPv6 address needs brackets in a URL and in a cURL entry.
     */
    public static function bracket(string $host): string
    {
        return str_contains($host, ':') ? "[{$host}]" : $host;
    }
}
