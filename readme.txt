=== CardanoPress - Initial Stake Pool Offering Dashboard ===
Contributors: pbwebdev, gaft
Donate link: https://www.paypal.com/donate/?hosted_button_id=T8MR6AMVWWGK8
Tags: cardano, blockchain, web3, ada, token-gating
Requires at least: 5.9
Tested up to: 7.2.99
Stable tag: 2.0.1
Requires PHP: 8.2
License: GPLv3
License URI: https://www.gnu.org/licenses/licenses.html
Requires Plugins: cardanopress

Integrate the Cardano blockchain with your WordPress website. Merging Web2 and Web3.


== Description ==

The CardanoPress Initial Stake Pool Offering (ISPO) Dashboard allows any project to run their own ISPO. The plugin comes
 with a dashboard calculator layout and a delegation mechanism to allow wallets, that can connect to decentralised
 application websites, to delegate directly to the ISPO stake pools within a few clicks.

 These mechanisms and designed features were created to improve the user experience for anyone that is new to ISPOs and
 want to ensure that they are delegating to the correct stake pools in a safe manner.

 These layouts and user experiences have been inspired by other successful ISPOs in the Cardano ecosystem such as Genius
  Yield and Flac Finance.

Our plugin does the heavy lifting allowing users to easily connect their wallets and interact with the ISPO dashboard.

We are supporting various wallets including:

* Nami
* Eternl
* Typhon
* GeroWallet
* Flint
* Yoroi (to a point)
* NuFi
* Cardwallet


This plugin requires the parent plugin [CardanoPress](https://wordpress.org/plugins/cardanopress/), which reads the
Cardano blockchain through a Chain Provider, Demeter or Blockfrost, set up in its settings.

The plugin is created by the team at [PB Web Development](https://pbwebdev.com).

You can find out more information about CardanoPress and our blockchain integrations at [CardanoPress.io](https://cardanopress.io).

= Example Use Cases =

One notable project that is using the ISPO plugin is GoKey.network, who have used it to allow users calculate how many
potential tokens they will earn in the ISPO by using their calculator.

They also use it to display the current stake pool delegation statistics and allow users to easily delegate to the ISPO
stake pool using the wallet connector within a few clicks.


== Screenshots ==
1. CardanoPress ISPO configuration screen
2. GoKey ISPO Rewards Calculator
3. GoKey ISPO Stake Pool Stats & Delegation


== Follow Us ==

Follow us on [Twitter](https://twitter.com/cardanopress)
View all of our repos on [GitHub](https://github.com/CardanoPress/)
View all of our documentation and resources on our [website](https://cardanopress.io)


== Installation ==

The CardanoPress ISPO Plugin requires the parent plugin [CardanoPress](https://wordpress.org/plugins/cardanopress/). The
CardanoPress plugin manages the communication with the Cardano blockchain and wallet integrations. Please ensure you
install and configure the core CardanoPress plugin before installing the ISPO plugin.

This plugin requires your own standalone WordPress installation and access to the web server to add a line of code to your htaccess file.

1. Installing the CardanoPress ISPO Plugin
Find the plugin in the list at the backend and click to install it. Or, upload the ZIP file through the admin backend. Or, upload the unzipped cardanopress-ispo folder to the /wp-content/plugins/ directory.

2. Activate the plugin
Navigate to Plugins from the WordPress admin area and activate the CardanoPress - ISPO plugin.
The plugin will create the base pages for all that you need.

3. Configure the plugin
Navigate to the configuration screen for the plugin. Here you can configure the stake pool details and certain variables
 around how your ISPO will work.

4. Customising the Template
You can now create a menu link from your website's main navigation to the ISPO dashboard page. You can also customised
the plugins template layout. We have create the template in a way that will allow you to override the template.

Navigate to the plugin folder in your WordPress installation and copy the template layout,

`/wp-content/plugins/cardanopress-ispo/templates/page/Dashboard.php`

Copy this to your child theme in the folder

`/wp-content/themes/<YOUR-THEME>/cardanopress/ispo/page/Dashboard.php`

Override and customise as needed.

For more detailed documentation and tutorials on how to use the plugin, please visit the [CardanoPress documentation website](https://cardanopress.io).


== Get Support ==

We have community support available on our website under the [CardanoPress forums](https://cardanopress.io/community/). We also have an online chat support via our [Discord server](https://discord.gg/CEX4aSfkXF). We encourage you to use the forums first though as it will help others that read through the forums for support.


== Frequently Asked Questions ==

= Can I Get Paid Support? =

Yes you can, we offer subscription to support for our plugins and consultation to help get your project started and to a professional level.

= Where Can I See Other Projects That Are Using CardanoPress? =

If you visit our main website, [CardanoPress.io](https://cardanopress.io), there will be a section dedicated to all the websites and projects that have built using CardanoPress.

= Can I customise the look and feel of the plugin? =

Yes, we've built the plugin and sub plugins with hooks and template layouts that can over overridden in a child theme. We've followed the same methods as WooCommerce where you simply need to copy the template files into your child theme to start overriding the layouts.

We've also taking into account page builders and created short codes for all the template parts of the theme. This will allow builders such as Divi, Elementor, WPBakery to be used with CardanoPress.


== Privacy ==
This plugin does not collect or process any personal user data unless you expressively opt-in.


== Changelog ==
You can follow our [GitHub release](https://github.com/CardanoPress/plugin-ispo/releases) for full details on updates
to the plugins.

= 2.0.1 =
- Security fix. Please update, then clear your page cache
- Confirm the page's pool before a delegation starts
- Fix extra rewards with quotes or accented letters showing wrongly or not at all
- Show the first saved pool, with its own rewards, on a page whose Showcase Pool was removed from the settings
- Fix the export failing for pools upgraded from before 1.3.0 until the pool settings are saved again
- A pool entered as Testnet before 1.3.0 is read on Mainnet, as in the pool settings since 1.3.0, so its export can hold no delegators. Remove that pool if it is not on Mainnet
- Fix a fatal error on WordPress 6.4 and older when a shortcode is used without attributes

= 1.11.8 =
- Security fix for sites on PHP 7.4. WordPress does not offer 1.11.8 as an update: install the attached cardanopress-ispo-1.11.8.zip by hand from [GitHub Releases](https://github.com/CardanoPress/plugin-ispo/releases), then clear your page cache

= 2.0.0 =
- Require PHP 8.2 or higher; on older PHP, ISPO stays inactive and shows an admin notice
- Show an admin notice while CardanoPress is older than 2.0.0, which lets a site choose Demeter or Blockfrost as the Chain Provider
- Update the bundled CardanoPress framework to 3.0.0
- Update package and dependencies

= 1.11.7 =
- Fix a fatal error on pages using the ISPO Dashboard template while CardanoPress is not running
- Update package and dependencies

= 1.11.6 =
- Show the saved pool ID on the ISPO Dashboard when its details cannot be loaded
- Hide the Dashboard start or end date when it is not set
- Keep the pool details on the ISPO Dashboard when a pool data refresh fails, and hide the Cardanoscan link when the pool is unknown
- Fix the rewards calculator showing Epoch 0 or a negative estimate when a rewards date is not set
- Fix the rewards calculator going negative, and stop saving pool settings, when the conclude epoch is before the commence epoch
- Show the rewards end date as the end of the conclude epoch, when rewards stop counting
- Fix the pool settings refilling a cleared commence or conclude epoch with the default on the next save, and the export failing or tracking counting the wrong epochs while a pool's epoch is blank
- Fix rewards tracking, the export and wallet sign-in failing, and the calculator showing zero, when a ratio, minimum, maximum or multiplier is cleared in the pool settings; these fields are now required
- Count each epoch once in tracked rewards while an ISPO runs
- Show a "Delegate before" date on the ISPO Dashboard: the last moment a new delegation still earns rewards
- Fix the rewards calculator freezing, and stop saving pool settings, when the maximum ADA is below the minimum ADA
- Only administrators can force cached pool data to refresh
- Update the bundled CardanoPress framework to 2.19.5
- Update package and dependencies

= 1.11.5 =
- Fix a fatal error on the ISPO Dashboard and Countdown pages when no pool is set up
- Fix the ISPO rewards staying on the earlier user after a plugin signs a user in or out later in the same request
- Fix the ISPO template shortcode rendering nothing since 1.10.2
- Fix a fatal error on sites running CardanoPress 1.12.0 to 1.28.0
- Stop admin-ajax requests without an action from logging PHP warnings
- Update the bundled CardanoPress framework to 2.19.4 (Guzzle 7.18.0)
- Update package and dependencies

= 1.11.4 =
- Let other CardanoPress plugins find the bundled framework in ISPO on a cold start
- Fix a fatal error on the ISPO admin pages after a pool is saved without a Bech32 ID
- Add the missing index.php guards to the plugin's root vendor folders
- Update the bundled CardanoPress framework to 2.19.3 (Guzzle 7.17.4)
- Update package and dependencies

= 1.11.3 =
- Fix PHP 8.4 deprecation notices from the bundled CSV library, which could corrupt exports
- Fix a PHP warning on the settings page; saving now shows the standard "Settings saved." notice, or what went wrong
- Update the bundled framework to 2.19.1

= 1.11.2 =
- Fix a fatal error when Blockfrost rate limits a request; it is now retried after a short backoff
- Mask the configured Blockfrost project IDs in request errors
- The export now stops with an error instead of sending a partial file when a chain data request fails or an epoch passes the export page limit
- Add an export page limit of 1000 pages per epoch; the new `cp-ispo-max_pagination_pages` filter sets it and reward tracking's 100-page limit
- Only users who can manage options can run the export
- Reward tracking answers unexpected input with an error message, and stops reading an account's history after 100 pages
- Show an error and enable the buttons again when a delegation or tracking request fails
- Once the wallet has sent a delegation, keep Delegate disabled on the page and tell the user not to delegate again if the site does not confirm it was recorded
- Show zero instead of NaN in the rewards calculator when the pool settings are empty, and leave unset start and end dates empty
- Update the bundled framework to 2.19.0 and the Jetpack autoloader to 6.0.4

= 1.11.1 =
- Security: bundle framework 2.18.2 to harden template shortcodes

= 1.11.0 =
- Bundle with Vite and now pure ESM
- Fully-typed codebase; including assets

= 1.10.2 =
- Chore: update dependencies
- Minor code updates; stricter and clearer

= 1.10.1 =
- Enqueue script for old templates

= 1.10.0 =
- Handle incorrect types
- Controlled components
- Updated dependencies

= 1.9.0 =
- Corrected a text-domain used in migration
- Setup the settings page on 'init' hook
- Fixed translations loaded early
- Updated dependencies

= 1.8.0 =
- Add index.php to all folders
- Update dependencies

= 1.7.0 =
- Added export data to a CSV file; available hooks:
  - `cp-ispo-export_qualified_epoch`
  - `cp-ispo-export_csv_headers`
  - `cp-ispo-export_csv_data`

= 1.6.0 =
- Use and return the correct types
- Stop using `@`prefixed attributes
- Sample template for extra rewards

= 1.5.0 =
- Correctly render provided templates in block themes

= 1.4.1 =
- Corrected version requirements
- Add new `requires` plugins header

= 1.4.0 =
- extra reward data via filter `cp-ispo-extra_tracked_rewards`
- pass down more useful hook parameters
- show successful tracking rewards notice
- customizable messages; ajax, error, & script
- check for already delegated account
- minor code fixes and improvements

= 1.3.1 =
fix ration to be parsed as float

= 1.3.0 =
Customizable toUTC date format; cp-ispo-date_format
Re-use filterable core ajax error messages
Added cp-ispo_component and cp-ispo_template shortcodes
Support multi-pool with unique showcase pages

= 1.2.0 =
An updated framework with prefixed dependencies
Handle data for unprepared pool network
Sanitize input stake address

= 1.1.0 =
Official repository release (exact same version as 0.8.0)

= 1.0.0 =
First stable release (exact same version as 0.7.0)


== Upgrade Notice ==
Please ensure that you back up your website before upgrading or modifying any of the code.

= 2.0.1 =
Security fix. Update ISPO and clear your page cache. ISPO 2.x needs PHP 8.2+. On PHP 7.4 with ISPO below 1.11.8, look for 1.11.8 at github.com/CardanoPress/plugin-ispo/releases and install it by hand. Before Blockfrost closes, switch Chain Providers using PHP 8.2+ and CardanoPress 2.x.

= 2.0.0 =
Requires PHP 8.2 or higher; update PHP first. Update CardanoPress to 2.0.0 or higher to choose Demeter or Blockfrost as the Chain Provider before Blockfrost closes.

= 1.11.2 =
Fixes a fatal error when Blockfrost rate limits a request, and the export no longer sends partial files. The next major version of CardanoPress - ISPO requires PHP 8.2 or higher; update PHP before updating to it.
