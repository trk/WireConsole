<?php

declare(strict_types=1);

namespace ProcessWire;

return [
	'title' => 'Console',
	'version' => 223,
	'summary' => 'Administrative workspace for system health, schema migrations, queues, seeders, scheduled tasks, database backups, testing, AI skills, and activity logs.',
	'author' => 'Iskender TOTOGLU',
	'href' => 'https://github.com/trk/WireConsole',
	'icon' => 'terminal',
	'singular' => true,
	'autoload' => false,
	'reactCapabilities' => ['workspace', 'icons', 'commandSearch'],
	'useNavJSON' => true,
	'page' => [
		'name' => 'wire-console',
		'parent' => 'setup',
		'title' => 'Console',
	],
	'permission' => 'wire-console',
	'permissions' => [
		'wire-console' => 'Access Console workspace (Setup > Console)',
		'wire-console-migrations' => 'Console: View schema migrations',
		'wire-console-queues' => 'Console: View background queues and failed jobs',
		'wire-console-seeding' => 'Console: View database seeders',
		'wire-console-scheduling' => 'Console: View scheduled cron tasks',
		'wire-console-backup' => 'Console: View SQL database backups',
		'wire-console-testing' => 'Console: View Pest PHP and Playwright E2E test runners',
		'wire-console-boost' => 'Console: View ProcessWire Boost AI guidelines, skills, and MCP status',
		'wire-console-logs' => 'Console: View Console audit trail and ProcessWire logs',
	],
	'requires' => [
		'PHP>=8.4',
		'ProcessWire>=3.0.271',
		'Inertia',
		'React',
	],
];
