<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;
use Illuminate\Http\Request;

class TrustProxies extends Middleware
{
    /**
     * The trusted proxies for this application.
     *
     * @var array<int, string>|string|null
     */
    protected $proxies;

    /**
     * The current proxy header mappings.
     *
     * Note: Request::HEADER_X_FORWARDED_HOST is intentionally NOT trusted to
     * prevent Host header injection / open redirects (CVE-2025-50578). A spoofed
     * X-Forwarded-Host header must never influence getHost()/url()/asset().
     *
     * @var int
     */
    protected $headers = Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_AWS_ELB;

    /**
     * Create a new middleware instance.
     *
     * The set of trusted proxies is read from the TRUSTED_PROXIES env var
     * (comma-separated CIDRs/IPs). When it is unset or empty no proxy is
     * trusted. The special value "*" trusts whatever address connects to
     * Heimdall directly, and no other address in X-Forwarded-For.
     *
     * Entries may be quoted one by one. A range whose prefix length is not a
     * plain number, such as 10.0.0.0/255.0.0.0, is left out: Symfony would
     * fail on it in every request.
     *
     * @return void
     */
    public function __construct()
    {
        $trustedProxies = trim((string) env('TRUSTED_PROXIES'));

        if ($trustedProxies === '*') {
            $this->proxies = '*';
        } else {
            $this->proxies = array_values(array_filter(
                array_map(fn ($proxy) => trim($proxy, " \t\n\r\0\x0B\"'"), explode(',', $trustedProxies)),
                fn ($proxy) => preg_match('~^[^/]+(/\d+)?$~D', $proxy) === 1
            ));
        }
    }

    /**
     * Sets the trusted proxies on the request.
     *
     * Without a list the framework falls back to trusting every proxy on
     * hosting platforms, some of which it recognises by the Host header alone.
     * That header is the client's to choose, so no list means no trust here.
     *
     * @return void
     */
    protected function setTrustedProxyIpAddresses(Request $request)
    {
        if (! empty($this->proxies())) {
            parent::setTrustedProxyIpAddresses($request);
        }
    }
}
