<?php

if (!function_exists('sby_on_plugin_activation')) {
    function sby_on_plugin_activation($plugin)
    {
        if (basename($plugin) !== 'youtube-feed.php') {
            return;
        }

        // Activating Pro deactivates Free. Activating Free leaves Pro running:
        // Free stands down on boot while Pro is active (SMASH-2970).
        if (false !== strpos($plugin, 'feeds-for-youtube')) {
            return;
        }

        foreach (sby_get_active_plugins() as $basename) {
            if ($basename === 'feeds-for-youtube/youtube-feed.php') {
                deactivate_plugins($basename);

                return;
            }
        }
    }

    function sby_get_active_plugins()
    {
        if (is_multisite()) {
            $active_plugins = array_keys((array)get_site_option('active_sitewide_plugins', array()));
        } else {
            $active_plugins = (array)get_option('active_plugins', array());
        }

        return $active_plugins;
    }
}

add_action('activated_plugin', 'sby_on_plugin_activation');