<?php

namespace EasyTransac\Commerce\Tests;

use EasyTransac\Core\ICaller;
use EasyTransac\Core\Security;
use EasyTransac\Core\Services;

final class Fixtures
{
    public static function signedPost(array $data, string $key): array
    {
        $data['Signature'] = Security::getSignature($data, $key);

        return $data;
    }

    public static function apiResponse(array $result, string $key): string
    {
        return json_encode(['Code' => 0, 'Result' => $result, 'Signature' => Security::getSignature($result, $key)]);
    }

    /**
     * Replaces the HTTP layer: records each call and answers with the next queued body.
     */
    public static function fakeCaller(array $responses, array &$calls): ICaller
    {
        $caller = new class ($responses, $calls) implements ICaller {
            /** @var array */
            private $responses;
            /** @var array */
            public $calls;

            public function __construct(array $responses, array &$calls)
            {
                $this->responses = $responses;
                $this->calls = &$calls;
            }

            public function call($url, $params = [])
            {
                $this->calls[] = ['url' => $url, 'args' => $params];
                if (!$this->responses) {
                    throw new \Exception('Operation timed out');
                }

                return array_shift($this->responses);
            }

            public function setHeaders($headers)
            {
                return $this;
            }

            public function getHeaders()
            {
                return [];
            }

            public function setTimeout($second)
            {
                return $this;
            }

            public function isAvailable()
            {
                return true;
            }

            public function isTLSv12Available()
            {
                return true;
            }

            public function addHeaders($headers)
            {
                return $this;
            }
        };
        Services::getInstance()->setCaller($caller);

        return $caller;
    }
}
