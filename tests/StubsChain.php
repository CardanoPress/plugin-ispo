<?php

/**
 * @package ThemePlate
 */

namespace Tests;

use CardanoPress\Clients\BlockfrostClient;
use CardanoPress\Dependencies\Psr\Log\NullLogger;
use PBWebDev\CardanoPress\Blockfrost;

/**
 * Answers every chain request of the CardanoPress Blockfrost class from a callback, without HTTP.
 */
trait StubsChain
{
    /** @var array<int, array{endpoint: string, query: array<string, mixed>}> */
    protected array $chainRequests = [];

    /** @param callable(string, array<string, mixed>): array{status_code: int, data: mixed} $responder */
    protected function stubChain(callable $responder): void
    {
        require_once dirname(__DIR__) . '/.cache/cardanopress/src/Blockfrost.php';

        $this->chainRequests = [];
        $recorder = function (string $endpoint, array $query) use ($responder): array {
            $this->chainRequests[] = compact('endpoint', 'query');

            return $responder($endpoint, $query);
        };

        $client = new class ($recorder) extends BlockfrostClient {
            /** @var callable(string, array<string, mixed>): array{status_code: int, data: mixed} */
            private $responder;

            /** @param callable(string, array<string, mixed>): array{status_code: int, data: mixed} $responder */
            public function __construct(callable $responder)
            {
                parent::__construct('preprodstub');

                $this->responder = $responder;
            }

            /**
             * @param array<string, mixed> $options
             * @return array{status_code: int, data: mixed}
             */
            public function request(string $method, string $endpoint, array $options = []): array
            {
                return ($this->responder)($endpoint, $options['query'] ?? []);
            }
        };

        add_action('cardanopress_blockfrost_init', static function (Blockfrost $blockfrost) use ($client): void {
            $blockfrost->useLogger(new NullLogger());
            $blockfrost->setClient($client);
        });
    }

    protected function unstubChain(): void
    {
        remove_all_actions('cardanopress_blockfrost_init');
    }
}
