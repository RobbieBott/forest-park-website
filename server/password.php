<?php
// Used by fp-password: the new password comes in quietly, never on the command line.
$user = get_user_by('login', $args[0] ?? '') ?: WP_CLI::error('There is nobody with that user name.');
wp_set_password(stream_get_contents(STDIN), $user->ID);
WP_CLI::success("Password set for {$user->user_login}.");
