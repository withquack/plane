<?php

/*
 * QuackPlane's own English, over Pelican's and Filament's (Language.php sets these after setting Pelican's labels as
 * sentences). By namespace ("*" is Pelican's own lines), then by group, as the keys are written in their files.
 *
 * The voice is design.md's: concrete, true things; the limit said as plainly as the feature; a title or a button is a
 * sentence, and a name keeps its capitals. The reader's words, not the panel's: ports, not allocations; people with
 * access to a server, not subusers; folders, not directories. A success says what happened in a word or two
 * ("Saved", "Renamed"), as confirm.blade.php shows it in the box it happened in; a failure says what to do next.
 *
 * Words vault's guides quote (Console, Files, Settings, "Set up again", Backups, "Back up now", "API keys", "ID") are kept as
 * they are; change them only together with vault.
 */

return [
    '*' => [
        'activity' => [
            'auth' => [
                'fail' => 'Failed to log in',
                'password-reset' => 'Set a new password',
                'checkpoint' => 'Was asked for a two-factor code',
                'recovery-token' => 'Used a two-factor recovery code',
                'token' => 'Gave a two-factor code',
                'ip-blocked' => 'Refused a request for <b>:identifier</b> from an IP address not allowed',
                'sftp' => [
                    'fail' => 'Failed to log in over SFTP',
                ],
            ],
            'user' => [
                'api-key' => [
                    'create' => 'Made API key <b>:identifier</b>',
                ],
                'ssh-key' => [
                    'create' => 'Added SSH key <b>:fingerprint</b>',
                    'delete' => 'Removed SSH key <b>:fingerprint</b>',
                ],
                'sftp-password' => 'Set an SFTP password',
                'two-factor' => [
                    'create' => 'Turned two-factor authentication on',
                    'delete' => 'Turned two-factor authentication off',
                ],
                // Support checking the PIN a person gave them (SupportPin), in that person's activity.
                'support-pin' => [
                    'match' => 'Checked the support PIN: it matched, so it has ended',
                    'old' => 'Checked a support PIN that had already ended',
                    'miss' => 'Checked a support PIN that did not match',
                ],
            ],
            'server' => [
                'console' => [
                    'command' => 'Sent "<b>:command</b>"',
                ],
                'power' => [
                    'kill' => 'Killed the server',
                    // By nobody: a start that waited for a login to its game's maker (Login).
                    'no-login' => 'Stopped the server, as nobody logged in to <b>:to</b>',
                ],
                'login' => [
                    'forget' => 'Had the server forget its <b>:to</b> login',
                ],
                'eula' => [
                    'accept' => 'Accepted the Minecraft EULA by starting the server',
                ],
                'backup' => [
                    'restore' => 'Started restoring the <b>:name</b> backup (deleting the other files first: <b>:truncate</b>)',
                    'restore-complete' => 'Finished restoring the <b>:name</b> backup',
                    'restore-failed' => 'Could not finish restoring the <b>:name</b> backup',
                    'restore-as-new' => 'Started a new server from the <b>:source</b> backup',
                    'start' => 'Started the <b>:name</b> backup',
                    'complete' => 'Finished the <b>:name</b> backup',
                    'fail' => 'The <b>:name</b> backup failed',
                    'rename' => 'Renamed the <b>:old_name</b> backup to <b>:new_name</b>',
                ],
                'database' => [
                    'create' => 'Created the <b>:name</b> database',
                    'rotate-password' => 'Changed the password of the <b>:name</b> database',
                    'delete' => 'Deleted the <b>:name</b> database',
                ],
                'file' => [
                    'read' => 'Opened <b>:file</b>',
                    'copy' => 'Copied <b>:file</b>',
                    'create-directory' => 'Created the folder <b>:directory:name</b>',
                    'pull' => 'Downloaded <b>:url</b> into <b>:directory</b>',
                    'rename' => 'Moved or renamed <b>:from</b> to <b>:to</b>|Moved or renamed <b>:count</b> files in <b>:directory</b>',
                    'write' => 'Saved <b>:file</b>',
                    'upload' => 'Started an upload',
                ],
                'sftp' => [
                    'denied' => 'Refused over SFTP, without the access to do it',
                    'write' => 'Changed <b>:files</b>|Changed <b>:count</b> files',
                    'create-directory' => 'Created the folder <b>:files</b>|Created <b>:count</b> folders',
                    'rename' => 'Moved or renamed <b>:from</b> to <b>:to</b>|Moved or renamed <b>:count</b> files',
                ],
                // A server's allocations are its ports (Ports, Network.php).
                'allocation' => [
                    'create' => 'Opened <b>:allocation</b>',
                    'notes' => 'Changed what <b>:allocation</b> is for from "<b>:old</b>" to "<b>:new</b>"',
                    'primary' => 'Made <b>:allocation</b> the port players join by',
                    'delete' => 'Closed <b>:allocation</b>',
                ],
                'schedule' => [
                    'update' => 'Changed the <b>:name</b> schedule',
                    'execute' => 'Ran the <b>:name</b> schedule by hand',
                ],
                'task' => [
                    'create' => 'Added a <b>:action</b> task to the <b>:name</b> schedule',
                    'update' => 'Changed a <b>:action</b> task in the <b>:name</b> schedule',
                    'delete' => 'Removed a <b>:action</b> task from the <b>:name</b> schedule',
                ],
                'settings' => [
                    'description' => 'Changed the description from "<b>:old</b>" to "<b>:new</b>"',
                    'reinstall' => 'Reinstalled the server',
                ],
                'startup' => [
                    'image' => 'Changed the Docker image from <b>:old</b> to <b>:new</b>',
                    'command' => 'Changed the startup command from <b>:old</b> to <b>:new</b>',
                ],
                // Subusers are the people a server is shared with (Users). Each is on the staff once they take up an invite,
                // by the first four (Invite); the fifth is of one added by the API, and of those added before invites waited.
                'owner' => ['change' => 'Took over the server from <b>:from</b>'],
                'subuser' => [
                    'invite' => 'Invited <b>:email</b>',
                    'again' => 'Invited <b>:email</b> again',
                    'cancel' => 'Canceled the invite to <b>:email</b>',
                    'join' => 'Joined the staff',
                    'create' => 'Invited <b>:email</b>',
                    'update' => 'Changed what <b>:email</b> may do',
                    'delete' => 'Removed <b>:email</b>',
                ],
                'mount' => [
                    'update' => "Changed the server's mounts",
                ],
                'crashed' => 'The server crashed',
            ],
        ],

        // The admin dashboard is titled by its name in the list of pages, and says its version once, in its own box.
        // Its groups of pages are named for what is in them: "Server" held Eggs, Nodes and Servers, and "User" held
        // Users, each a group named for one of its own rows.
        'admin/dashboard' => [
            'heading' => 'Dashboard',
            'version' => '',
            'server' => 'Hosting',
            'user' => 'People',
        ],

        // Health's button says what it does: the checks run again, now (health.blade.php is the page). Each result
        // says what was found, with the figures, in a sentence.
        'admin/health' => [
            'refresh' => 'Check now',
            'results_refreshed' => 'Checked',
            'checked' => 'Checked :time',
            'results' => [
                'cache' => [
                    'failed_retrieve' => 'Could not write a value to the cache and read it back.',
                    'failed' => 'The cache failed: :error',
                ],
                'debugmode' => [
                    'ok' => 'Debug mode is off',
                    'failed' => 'Debug mode should be :expected, and is :actual',
                ],
                'environment' => [
                    'ok' => 'Set to :actual',
                    'failed' => 'Set to :actual, where it should be :expected',
                ],
                'nodeversions' => [
                    'ok' => 'Every node is up to date',
                    'failed' => ':outdated of :all nodes are out of date',
                    'no_nodes_created' => 'No nodes yet',
                    'no_nodes' => 'No nodes',
                    'all_up_to_date' => 'All up to date',
                    'outdated' => ':outdated of :all out of date',
                    'incompatible' => ':incompatible of :all too old',
                    'failed_incompatible' => ':incompatible of :all nodes run a Wings older than :min, the oldest this panel works with',
                ],
                'panelversion' => [
                    'ok' => 'Up to date',
                    'failed' => 'This is :currentVersion; the latest is :latestVersion',
                    'unavailable' => 'Could not ask GitHub for the latest version',
                ],
                'schedule' => [
                    'failed_last_ran' => 'The scheduler last ran more than :time minutes ago',
                    'failed_not_ran' => 'The scheduler has not run yet',
                ],
            ],
        ],

        // The admin side's most read help, said shortly.
        'admin/egg' => [
            'model_label' => 'egg',
            'name_help' => 'What the egg is called, wherever it is listed.',
            'description_help' => 'Shown with its name.',
            'uuid_help' => 'Wings knows the egg by this.',
            'author_help' => 'Who made this version of the egg.',
            'author_help_edit' => 'Who made this version of the egg. Importing one by someone else changes it.',
        ],
        'admin/node' => [
            'model_label' => 'node',
            'port_help' => "Behind Cloudflare's proxy, use 8443, one of the ports Cloudflare carries websockets on.",
        ],
        'admin/server' => [
            'model_label' => 'server',
            'locked' => 'Locked',
        ],
        'admin/setting' => [
            'general' => ['uploadable_avatars' => 'People may upload a picture of themselves'],
        ],
        'admin/user' => [
            'model_label' => 'user',
            'is_managed_externally' => 'Managed elsewhere',
        ],

        // A thing's name as a word in a sentence: "New node", "Delete egg" (Language.php turns off Filament's capitals).
        'admin/apikey' => ['model_label' => 'application API key'],
        // These two keep one name for one and for many; the second is a page's title ("Backup hosts").
        'admin/backup' => ['model_label' => 'backup|Backups'],
        'admin/backuphost' => ['model_label' => 'backup host|Backup hosts'],
        'admin/databasehost' => ['model_label' => 'database host'],
        'admin/mount' => ['model_label' => 'mount'],
        'admin/plugin' => ['model_label' => 'plugin'],
        'admin/role' => ['model_label' => 'role'],
        'admin/webhook' => [
            'model_label' => 'webhook',
            'help_text' => 'A value from the event goes in double braces: {{name}} becomes its name.',
        ],

        // The account: a new password is called that, and asked for twice under the same name.
        'profile' => [
            'password' => 'New password',
            'password_confirmation' => 'New password, again',
        ],

        'server/console' => [
            'command' => 'Command, without /',
            'copied' => 'Copied',
            'copy_failed' => 'Could not copy the log',
            'websocket_error' => [
                'title' => 'The console could not connect',
                'body' => "The server's machine did not answer. It may be starting; try again in a minute.",
            ],
        ],

        'server/startup' => [
            'notification_startup' => 'Saved',
            'enable_preview' => 'Show with values',
            'disable_preview' => 'Show as written',
            'notification_docker' => 'Saved',
            'variables' => 'Variables',
            'update' => ':variable saved',
            'fail' => 'Could not save :variable',
            'validation_fail' => ':variable does not fit',
        ],

        'server/backup' => [
            'is_locked' => 'Locked',
            'backup_status' => [
                'in_progress' => 'Backing up',
                'successful' => 'Done',
            ],
            'actions' => [
                'create' => [
                    'notification_success' => 'Backing up',
                    'notification_fail' => 'Could not back up',
                    'ignored' => 'Leave out',
                    'locked' => 'Lock it',
                    'lock_helper' => 'A locked backup can not be deleted until it is unlocked.',
                    'include_config' => "Keep the server's settings with it",
                    'include_config_helper' => 'Its egg, Docker image, size, ports and the variables you can see, so an admin can make a new server from the backup.',
                ],
                'rename' => [
                    'new_name' => 'Name',
                    'notification_success' => 'Renamed',
                ],
                'restore' => [
                    'helper' => 'The server stops, and until the backup is back it can not be started, its files opened or another backup taken.',
                    'delete_all' => "Delete every file first, so only the backup's are left",
                    'notification_started' => 'Restoring',
                    'notification_success' => 'Restored',
                    'notification_fail' => 'Could not restore it',
                    'notification_fail_body_1' => 'The server can not restore a backup right now: it is installing, moving or suspended.',
                    'notification_fail_body_2' => 'Only a finished backup can be restored, and this one is still going or failed.',
                ],
                'delete' => [
                    'description' => 'Once deleted, :backup can not be restored.',
                    'notification_success' => 'Deleted',
                    'notification_fail' => 'Could not delete it',
                    'notification_fail_body' => "The server's machine did not answer. Try again in a minute.",
                ],
            ],
        ],

        'server/database' => [
            'remote' => 'Connects from',
            'name_hint' => 'Empty, it gets a name of its own.',
            'connections_from' => 'Connects from',
            'max_connections' => 'Connections at once, at most',
            'create_notification_fail' => 'Could not create :database',
            'delete_notification_fail' => 'Could not delete :database',
        ],

        // Who else may use a server, and what each may do, in a sentence apiece.
        'server/user' => [
            'title' => 'Staff',
            'notification_add' => 'Invited',
            'notification_edit' => 'Saved',
            'notification_delete' => 'Removed',
            'notification_failed' => 'Could not invite them',
            'permissions' => [
                'activity_desc' => "The server's activity log.",
                'startup_desc' => 'The startup command, Docker image and variables.',
                'settings_desc' => "The server's name and description, and reinstalling it.",
                'control_desc' => 'Starting, stopping and restarting the server, and its console.',
                'user_title' => 'Staff',
                'user_desc' => 'Who else may use the server. No one can change their own access, or give access they do not have.',
                'file_title' => 'Files',
                'file_desc' => "The server's files, here and over SFTP.",
                'allocation_title' => 'Ports',
                'allocation_desc' => "The server's ports.",
                'database_title' => 'Databases',
                'database_desc' => "The server's databases.",
                'backup_title' => 'Backups',
                'backup_desc' => "The server's backups.",
                'schedule_title' => 'Schedules',
                'schedule_desc' => "The server's schedules.",
                'mount_desc' => 'Folders the host shares with servers.',
                'startup_read' => 'See the startup command and variables.',
                'startup_update' => 'Change the variables.',
                'startup_docker_image' => 'Change the Docker image the server runs in.',
                'settings_rename' => 'Rename the server.',
                'settings_description' => 'Change its description.',
                'settings_reinstall' => 'Reinstall it, which runs its installer again.',
                'settings_change_icon' => 'Change its picture.',
                'activity_read' => 'See the activity log.',
                'websocket_connect' => 'Watch the console and the graphs.',
                'control_console' => 'Send commands to the console.',
                'control_start' => 'Start the server.',
                'control_stop' => 'Stop the server.',
                'control_restart' => 'Restart the server.',
                'control_kill' => 'Kill the server, which ends it without letting it finish stopping.',
                'user_create' => 'Invite people.',
                'user_read' => 'See who else has access.',
                'user_update' => 'Change what others may do.',
                'user_delete' => 'Remove people.',
                'file_create' => 'Create files and folders.',
                'file_read' => 'See which files there are, without opening or downloading them.',
                'file_read_content' => 'Open and download files.',
                'file_update' => 'Change files and folders.',
                'file_delete' => 'Delete files and folders.',
                'file_archive' => 'Pack files into archives, and unpack archives.',
                'file_sftp' => 'Do all of the above over SFTP too.',
                'allocation_read' => "See all of the server's ports. Everyone with access sees the one players join by.",
                'allocation_update' => 'Choose the port players join by, and note what each is for.',
                'allocation_delete' => 'Close ports.',
                'allocation_create' => 'Open ports.',
                'database_create' => 'Create databases.',
                'database_read' => 'See the databases.',
                'database_update' => "Change databases. Changing a password takes seeing passwords too.",
                'database_delete' => 'Delete databases.',
                'database_view_password' => "See the databases' passwords.",
                'schedule_create' => 'Create schedules.',
                'schedule_read' => 'See the schedules.',
                'schedule_update' => 'Change schedules.',
                'schedule_delete' => 'Delete schedules.',
                'backup_create' => 'Back up the server.',
                'backup_read' => 'See the backups.',
                'backup_delete' => 'Delete backups.',
                'backup_download' => 'Download backups, and with them every file on the server.',
                'backup_restore' => 'Restore backups, which can delete every file on the server first.',
                'mount_read' => 'See the mounts.',
                'mount_update' => 'Turn mounts on and off.',
            ],
        ],

        'server/mount' => [
            'description' => 'Folders the host shares with servers, for this one to use.',
            'no_mounts' => 'The host shares no folders this server can use.',
            'notification_updated' => 'Saved',
            'notification_updated_body' => 'Restart the server to use them.',
            'notification_failed' => 'Could not save the mounts',
        ],

        // A server's settings, in QuackHost's words: a server has a size, and ports.
        'server/setting' => [
            'server_info' => [
                'title' => 'About this server',
                'name' => 'Name',
                'description' => 'Description',
                'uuid' => 'UUID',
                'uuid_short' => 'ID',
                'node_name' => 'Node',
                'limits' => [
                    'title' => 'Size',
                    'disk' => 'Disk',
                    'allocations' => 'Ports',
                    'no_allocations' => 'Its own only',
                ],
                'sftp' => [
                    'title' => 'SFTP',
                ],
            ],
        ],

        // Pelican's "Network" is a server's ports.
        'server/network' => [
            'title' => 'Ports',
        ],

        // The list of servers, empty, says so plainly.
        'server/dashboard' => [
            'empty_own' => 'No servers yet',
            'empty_other' => 'Nothing shared with you yet',
            'tabs' => [
                'my' => 'Your servers',
                'other' => "Others' servers",
                'all' => 'All servers',
            ],
        ],
    ],

    'filament-panels' => [
        // The page for a new password is titled by what it does, its field is called what the account page calls it,
        // its button says what is sent, and its way back says "log in", as the family does.
        'auth/pages/password-reset/request-password-reset' => [
            'heading' => 'Reset your password',
            'form' => [
                'email' => ['label' => 'Email'],
                'actions' => ['request' => ['label' => 'Email me a link']],
            ],
            'actions' => ['login' => ['label' => 'Back to log in']],
        ],
        'auth/pages/password-reset/reset-password' => [
            'form' => ['email' => ['label' => 'Email']],
        ],

        // A thing's own page is titled by the thing, "Paper", where Filament writes "Edit Paper"; a new one, "New egg".
        'resources/pages/edit-record' => ['title' => ':label'],
        'resources/pages/view-record' => ['title' => ':label'],
        'resources/pages/create-record' => ['title' => 'New :label'],

        // Two-factor authentication, by what the reader does each time they log in, and on or off.
        'auth/multi-factor/app/provider' => [
            'management_schema' => [
                'actions' => [
                    'below_content' => 'A code from an app on your phone, such as 2FAS or Google Authenticator, each time you log in.',
                    'messages' => ['enabled' => 'On', 'disabled' => 'Off'],
                ],
            ],
        ],
        'auth/multi-factor/email/provider' => [
            'management_schema' => [
                'actions' => [
                    'label' => 'Codes by email',
                    'below_content' => 'A code sent to your email each time you log in.',
                    'messages' => ['enabled' => 'On', 'disabled' => 'Off'],
                ],
            ],
        ],
    ],
];
