<?php // __(file-not-translatable)

declare(strict_types=1);

namespace ProcessWire;

test('P2-3 & P2-4: ConsoleRuntime navSections strip /action/ and emit plain text without HTML entities', function (): void {
	$runtime = wcTestModule()->runtime();

	$adminBase = rtrim((string) wire()->config->urls->admin, '/');
	$payload = $runtime->buildWorkspacePayload('overview', [
		'actionUrl' => $adminBase . '/setup/wire-console/action/',
	]);

	$sections = is_array($payload['navSections'] ?? null) ? $payload['navSections'] : [];
	expect($sections)->not->toBeEmpty();
	foreach ($sections as $section) {
		foreach ($section['items'] ?? [] as $item) {
			$href = (string) ($item['href'] ?? '');
			expect($href)->not->toContain('/action/');
		}
	}

	$res = $runtime->executeReadOnlyMcpTool('pw_query', '{invalid-json');
	expect((string) ($res['message'] ?? ''))->not->toContain('&quot;')
		->and((string) ($res['message'] ?? ''))->not->toContain('&gt;');
});
