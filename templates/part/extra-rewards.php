<?php

/**
 * The template for displaying the extra rewards.
 *
 * This can be overridden by copying it to yourtheme/cardanopress/ispo/part/extra-rewards.php.
 *
 * @package ThemePlate
 * @since   0.1.0
 */

use PBWebDev\CardanoPress\ISPO\InputHelper;

// A copy of this template needs an ISPO release with this method to show the list.
// @phpstan-ignore function.alreadyNarrowedType
if (! method_exists(InputHelper::class, 'listNameOrItems')) {
    return;
}

$list = InputHelper::listNameOrItems($list ?? 'extraRewards');

if ('' === $list) {
    return;
}

?>

<template x-if="<?php echo esc_attr($list); ?>">
    <ul class="mt-2">
        <template x-for="reward in <?php echo esc_attr($list); ?>">
            <li x-text="reward"></li>
        </template>
    </ul>
</template>
