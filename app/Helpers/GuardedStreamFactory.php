<?php

namespace App\Helpers;

use App\Exceptions\BlockedUrlException;
use Phrity\Net\Context;
use Phrity\Net\SocketClient;
use Phrity\Net\SocketStream;
use Phrity\Net\StreamFactory;
use Psr\Http\Message\UriInterface;

/**
 * Opens the connections of a WebSocket client, and checks the address of each
 * before anything is sent.
 */
class GuardedStreamFactory extends StreamFactory
{
    public function __construct(private AppRequestGuard $guard)
    {
        parent::__construct();
    }

    public function createSocketClient(UriInterface $uri, ?Context $context = null): SocketClient
    {
        return new class ($uri, $context, $this->guard) extends SocketClient {
            public function __construct(UriInterface $uri, ?Context $context, private AppRequestGuard $guard)
            {
                parent::__construct($uri, $context);
            }

            public function connect(): SocketStream
            {
                $host = $this->uri->getHost();
                $isName = $this->guard->checkHost($host) === [];

                try {
                    return $this->connectChecked();
                } catch (BlockedUrlException $e) {
                    // Nothing was sent yet, so another address of the host will
                    // do. Its name stays the one for the certificate.
                    $ips = $isName ? $this->guard->allowedAddresses($host) : [];
                    if ($ips === []) {
                        throw $e;
                    }
                }

                $this->uri = $this->uri->withHost(HostResolver::bracket($ips[0]));
                if ($this->context->getOption('ssl', 'peer_name') === null) {
                    $this->context->setOption('ssl', 'peer_name', $host);
                }

                return $this->connectChecked();
            }

            private function connectChecked(): SocketStream
            {
                $stream = parent::connect();
                // "192.168.1.10:443" or "[fd00::1]:443"
                $address = (string) $stream->getRemoteName();

                try {
                    $this->guard->checkAddresses([trim(substr($address, 0, (int) strrpos($address, ':')), '[]')]);
                } catch (BlockedUrlException $e) {
                    $stream->close();

                    throw $e;
                }

                return $stream;
            }
        };
    }
}
