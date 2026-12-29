<?php

/**
 * @package ThemePlate
 * @since   0.1.0
 */

namespace PBWebDev\CardanoPress\ISPO;

use CardanoPress\Foundation\AbstractShortcode;
use CardanoPress\Traits\HasTemplateShortcodes;

class Shortcode extends AbstractShortcode
{
    use HasTemplateShortcodes {
        doTemplate as private renderTemplate;
    }

    protected Application $application;
    protected Component $component;

    public function __construct()
    {
        $this->application = Application::getInstance();
        $this->component = new Component(false);

        $this->setTemplates($this->application->getTemplates());
    }

    public function setupHooks(): void
    {
        add_shortcode('cp-ispo_component', $this->callback([$this, 'doComponent']));
        add_shortcode('cp-ispo_template', $this->callback([$this, 'doTemplate']));
        add_shortcode('cp-ispo_template_if', $this->callback([$this, 'doTemplateIf']));
    }

    /** WordPress 6.4 and older pass an empty string, not an empty array, for a shortcode without attributes. */
    private function callback(callable $method): \Closure
    {
        return static function ($attributes, ...$arguments) use ($method): string {
            return $method(is_array($attributes) ? $attributes : [], ...$arguments);
        };
    }

    /** @param array<string, mixed> $attributes */
    public function doTemplate(array $attributes): string
    {
        parse_str(str_replace('&amp;', '&', (string) ($attributes['variables'] ?? '')), $variables);

        if (! isset($variables['list'])) {
            return $this->renderTemplate($attributes);
        }

        $list = InputHelper::listNameOrItems($variables['list']);

        if ('' === $list) {
            return '';
        }

        // The list goes last, so that it stays whole on a server that splits variables at another separator.
        unset($variables['list']);
        $attributes['variables'] = http_build_query($variables + compact('list'), '', '&');

        return $this->renderTemplate($attributes);
    }

    /** @param array<string, string> $attributes */
    public function doComponent(array $attributes, ?string $content = null): string
    {
        $html = '<div ' . $this->component->cardanoPressISPO() . '>';
        $html .= apply_filters('the_content', $content);
        $html .= '</div>';

        return trim($html);
    }
}
