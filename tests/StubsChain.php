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
    /**
     * The project ID tells which network was asked, once a test gives each network its own.
     *
     * @var array<int, array{endpoint: string, query: array<string, mixed>, projectId: string}>
     */
    protected array $chainRequests = [];

    /** @param callable(string, array<string, mixed>, string): array{status_code: int, data: mixed} $responder */
    protected function stubChain(callable $responder): void
    {
        require_once dirname(__DIR__) . '/.cache/cardanopress/src/Blockfrost.php';

        $this->chainRequests = [];
        $recorder = function (string $endpoint, array $query, string $projectId) use ($responder): array {
            $this->chainRequests[] = compact('endpoint', 'query', 'projectId');

            return $responder($endpoint, $query, $projectId);
        };

        add_action('cardanopress_blockfrost_init', static function (Blockfrost $blockfrost) use ($recorder): void {
            $blockfrost->useLogger(new NullLogger());
            $blockfrost->setClient(self::stubClient($blockfrost->getClient(), $recorder));
        });
    }

    /** @param callable(string, array<string, mixed>, string): array{status_code: int, data: mixed} $responder */
    private static function stubClient(BlockfrostClient $replaced, callable $responder): BlockfrostClient
    {
        return new class ($replaced, $responder) extends BlockfrostClient {
            /** @var callable(string, array<string, mixed>, string): array{status_code: int, data: mixed} */
            private $responder;

            /** @param callable(string, array<string, mixed>, string): array{status_code: int, data: mixed} $responder */
            public function __construct(BlockfrostClient $replaced, callable $responder)
            {
                parent::__construct($replaced->secrets[0]);

                $this->responder = $responder;
            }

            /**
             * @param array<string, mixed> $options
             * @return array{status_code: int, data: mixed}
             */
            public function request(string $method, string $endpoint, array $options = []): array
            {
                return ($this->responder)($endpoint, $options['query'] ?? [], $this->secrets[0]);
            }
        };
    }

    protected function unstubChain(): void
    {
        remove_all_actions('cardanopress_blockfrost_init');
    }
}
