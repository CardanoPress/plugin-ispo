<?php

/**
 * @package ThemePlate
 * @since   0.1.0
 */

namespace PBWebDev\CardanoPress\ISPO;

use CardanoPress\Foundation\AbstractComponent;

class Component extends AbstractComponent
{
    protected Application $application;
    protected bool $echo;

    protected function initialize(): void
    {
        $this->application = Application::getInstance();
    }

    public function cardanoPressISPO(): string
    {
        $ration = $this->application->option('rewards_ration');
        $minAda = $this->application->option('rewards_minimum');
        $maxAda = $this->application->option('rewards_maximum');
        $commence = $this->application->option('rewards_commence');
        $conclude = $this->application->option('rewards_conclude');

        $this->application->enqueue('script', Manifest::HANDLE_PREFIX . 'script');

        return $this->attributes([
            'x-data' => 'cardanoPressISPO',
            // An empty value is left out, and the script would then read the pool of the page around this element.
            'data-pool' => $this->application->delegationPool()['pool_id'] ?: 'none',
            'data-ration' => $ration,
            'data-minimum' => $minAda,
            'data-maximum' => $maxAda,
            'data-commence' => $commence,
            'data-conclude' => $conclude,
        ]);
    }

    public function commenceUTC(): string
    {
        $commence = $this->application->option('rewards_commence');

        if (empty($commence)) {
            return $this->printOrReturn('');
        }

        return $this->printOrReturn(Actions::toUTC($commence));
    }

    public function concludeUTC(): string
    {
        $conclude = $this->application->option('rewards_conclude');

        if (empty($conclude)) {
            return $this->printOrReturn('');
        }

        // Rewards count the conclude epoch too, so the offering ends when the next epoch starts.
        return $this->printOrReturn(Actions::toUTC((string) ((int) $conclude + 1)));
    }

    public function delegateBeforeUTC(): string
    {
        $commence = $this->application->option('rewards_commence');
        $conclude = $this->application->option('rewards_conclude');

        if (! Manager::hasRewardsEpochs(compact('commence', 'conclude')) || (int) $commence > (int) $conclude) {
            return $this->printOrReturn('');
        }

        // Stake delegated in an epoch is active two epochs later, so the last delegation that still earns
        // must be on chain before the epoch ahead of the conclude epoch starts.
        return $this->printOrReturn(Actions::toUTC((string) ((int) $conclude - 1)));
    }

    public function allocatedTokens(): string
    {
        $tokens = $this->application->option('allocated_tokens');
        $value = is_numeric($tokens) ? number_format((float) $tokens) : '';

        return $this->printOrReturn($value);
    }

    public function cardanoscanLink(string $endpoint): string
    {
        $network = $this->application->userProfile()->connectedNetwork();
        $value = Actions::getCardanoscanLink($network, $endpoint);

        return $this->printOrReturn(esc_url($value));
    }
}
