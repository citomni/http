<?php
declare(strict_types=1);
/*
 * This file is part of the CitOmni framework.
 * Low overhead, high performance, ready for anything.
 *
 * For more information, visit https://github.com/citomni
 *
 * Copyright (c) 2012-present Lars Grove Mortensen
 * SPDX-License-Identifier: MIT
 *
 * For full copyright, trademark, and license information,
 * please see the LICENSE file distributed with this source code.
 */

/**
 * Regression suite using the real supplied engine and filesystem fixtures.
 *
 * Typical usage:
 *   php tests/template-engine/run.php
 *   CITOMNI_TEST_PARALLEL=1 php tests/template-engine/run.php    (also the parallel cases)
 *   php tests/template-engine/run.php /path/to/TemplateEngine.php --baseline=/path/to/old.php
 *
 * Notes:
 * - tests/run.php collects this suite like the others and runs it without arguments:
 *   src/Service/TemplateEngine.php against tests/fixtures/TemplateEngine.literal-fixed.php.txt.
 * - The differential cases compare the engine with the baseline. A baseline file that does
 *   not exist stops the suite with exit code 2 before anything is created.
 * - The parallel cases run only with CITOMNI_TEST_PARALLEL=1. worker.php is their worker
 *   process, not a suite.
 */
require dirname(__DIR__) . '/bootstrap.php';

use CitOmni\Http\Tests\App;
use CitOmni\Http\Tests\Cfg;
use CitOmni\Http\Tests\CountingProvider;
use function CitOmni\Http\Tests\makeRoot;
use function CitOmni\Http\Tests\removeTree;
use function CitOmni\Http\Tests\writeTemplate;
use function CitOmni\Http\Tests\callPrivate;
use function CitOmni\Http\Tests\loadBaseline;

$engineFile = $argv[1] ?? dirname(__DIR__, 2) . '/src/Service/TemplateEngine.php';
if (str_starts_with($engineFile, '--')) { $engineFile = dirname(__DIR__, 2) . '/src/Service/TemplateEngine.php'; }
$baselinePath = dirname(__DIR__) . '/fixtures/TemplateEngine.literal-fixed.php.txt';
foreach ($argv as $argument) {
	if (str_starts_with($argument, '--baseline=')) { $baselinePath = substr($argument, 11); }
}
// Every differential case needs the baseline, so a missing file stops the suite instead of leaving them out.
if (!is_file($baselinePath)) { fwrite(STDERR, 'Baseline not found: ' . $baselinePath . PHP_EOL); exit(2); }
$root = makeRoot();
define('CITOMNI_APP_PATH', $root);
define('CITOMNI_PUBLIC_ROOT_URL', 'https://public.example.test');
define('CITOMNI_ENVIRONMENT', 'dev');
require $engineFile;
$class = CitOmni\Http\Service\TemplateEngine::class;
$baseline = loadBaseline($baselinePath, $root);
$layers = ['app' => $root . '/templates', 'test/provider' => $root . '/provider'];
$passed = 0;
$failed = 0;
$skipped = 0;
$sequence = 0;

function same(mixed $expected, mixed $actual): void {
	if ($expected !== $actual) {
		throw new RuntimeException('Expected ' . var_export($expected, true) . '; got ' . var_export($actual, true));
	}
}
function raises(callable $call, string $contains, string $class = RuntimeException::class): void {
	try { $call(); } catch (Throwable $error) {
		if (!$error instanceof $class || !str_contains($error->getMessage(), $contains)) { throw $error; }
		return;
	}
	throw new RuntimeException('Expected exception containing ' . $contains);
}
function test(string $name, callable $call): void {
	global $passed, $failed;
	try { $call(); $passed++; echo 'PASS ' . $name . PHP_EOL; }
	catch (Throwable $error) { $failed++; echo 'FAIL ' . $name . ': ' . $error::class . ': ' . $error->getMessage() . PHP_EOL; }
}
function skip(string $name, string $reason): void {
	global $skipped;
	$skipped++; echo 'SKIP ' . $name . ': ' . $reason . PHP_EOL;
}
function engine(array $view = [], array $options = [], ?App $app = null): object {
	global $class, $layers;
	return new $class($app ?? new App($layers, $view), $options);
}
function renderSource(string $source, array $data = [], array $view = []): string {
	global $root, $sequence;
	$name = 'case-' . ++$sequence . '.html';
	writeTemplate($root, $name, $source);
	return engine($view)->renderToString($name . '@app', $data);
}
function differential(string $source, array $data = [], array $view = []): void {
	global $root, $sequence, $baseline, $layers;
	$name = 'diff-' . ++$sequence . '.html';
	writeTemplate($root, $name, $source);
	$new = engine($view)->renderToString($name . '@app', $data);
	$old = (new $baseline(new App($layers, $view)))->renderToString($name . '@app', $data);
	same($old, $new);
}

try {
	echo 'PHP ' . PHP_VERSION . ' / ' . PHP_OS_FAMILY . ' / OPcache CLI ' . ini_get('opcache.enable_cli') . PHP_EOL;
	test('Public render method signatures unchanged', function () use ($class) {
		foreach (['render' => 'void', 'renderToString' => 'string'] as $method => $type) {
			$reflection = new ReflectionMethod($class, $method);
			same(true, $reflection->isPublic()); same($type, (string)$reflection->getReturnType());
			$parameters = $reflection->getParameters();
			same(['ref', 'data'], array_map(fn($p) => $p->getName(), $parameters));
			same(['string', 'array'], array_map(fn($p) => (string)$p->getType(), $parameters));
			same([], $parameters[1]->getDefaultValue());
		}
	});

	$syntaxCases = [
		'Plain UTF-8 and trailing whitespace' => ['<p>æøå €</p> \n', [], '<p>æøå €</p> \n'],
		'Escaped echo' => ['{{ $value }}', ['value' => '<a "x">&'], '&lt;a &quot;x&quot;&gt;&amp;'],
		'Raw echo' => ['{{{ $value }}}', ['value' => '<b>raw</b>'], '<b>raw</b>'],
		'Missing echo fallback' => ['{{ $missing }}', [], ''],
		'Assignment' => ['{% set $a = 7 %}{{ $a }}', [], '7'],
		'If branch' => ['{% if $a === 1 %}one{% elseif $a === 2 %}two{% else %}other{% endif %}', ['a' => 1], 'one'],
		'Elseif branch' => ['{% if $a === 1 %}one{% elseif $a === 2 %}two{% else %}other{% endif %}', ['a' => 2], 'two'],
		'Else branch' => ['{% if $a === 1 %}one{% elseif $a === 2 %}two{% else %}other{% endif %}', ['a' => 3], 'other'],
		'Foreach with continue and break' => ['{% foreach ($rows as $i) %}{% if $i === 1 %}{% continue %}{% endif %}{% if $i === 4 %}{% break; %}{% endif %}{{ $i }}{% endforeach %}', ['rows' => [1,2,3,4,5]], '23'],
		'Nested continue level' => ['{% foreach ([1,2] as $i) %}{% foreach ([1,2] as $j) %}{{ $i }}{% continue 2; %}{% endforeach %}{% endforeach %}', [], '12'],
		'Nested break level' => ['{% foreach ([1,2] as $i) %}{% foreach ([1,2] as $j) %}{{ $i }}{% break 2 %}{% endforeach %}{% endforeach %}', [], '1'],
		'Inline PHP echo' => ['{?= "literal" ?}', [], 'literal'],
		'Inline PHP block' => ['{? $v = 5; echo $v; ?}', [], '5'],
		'Native PHP remains supported' => ['<?php echo "native"; ?>', [], 'native'],
		'Native short echo' => ['<?= "native" ?>', [], 'native'],
		'Unknown directive remains literal' => ['{% unknown example %}', [], '{% unknown example %}'],
		'Standalone block wrappers remain optional' => ['{% block plain %}body{% endblock %}', [], 'body'],
		'Standalone unresolved yield stripped as before' => ['a{% yield missing %}b', [], 'ab'],
		'Unclosed template comment discards tail' => ['a{# incomplete', [], 'a'],
		'Nested template comments' => ['a{# outer {# nested #} tail #}b', [], 'ab'],
		'Stray comment close stays literal' => ['a#}b{# c #}d', [], 'a#}bd'],
		'Controller override of charset' => ['{{ $value }}', ['value' => 'æøå', 'charset' => 'UTF-8'], 'æøå'],
	];
	foreach ($syntaxCases as $name => [$source, $data, $expected]) {
		test($name, fn() => same($expected, renderSource($source, $data)));
		test('Differential ' . $name, fn() => differential($source, $data));
	}
	test('Inline PHP disabled does not remove ordinary echoes', fn() => same('visible', renderSource('{? echo "hidden"; ?}{?= "hidden" ?}{{ "visible" }}', [], ['allow_php_tags' => false])));
	test('Inline PHP flag is not a sandbox for native PHP', fn() => same('native', renderSource('<?php echo "native"; ?>', [], ['allow_php_tags' => false])));

	writeTemplate($root, 'layout.html', 'BEGIN{% yield content %}END', 'provider');
	$literalCases = [
		'JavaScript path normalization' => <<<'TPL'
path = path.replace(/\\/g, '/').replace(/\/+$/, '');
TPL,
		'Dollar captures' => '$0 $1 $2 $99 ${1}',
		'Backslash captures' => '\\0 \\1 \\2 \\99',
		'Windows and UNC paths' => <<<'TPL'
const p = 'C:\\dev\\www'; const unc = '\\server\share'; C:\1\file.txt
TPL,
		'Empty block' => '',
		'Whitespace block' => " \t\r\n ",
		'Binary and Unicode block' => "æøå\0$1\r\n",
	];
	foreach ($literalCases as $name => $content) {
		test('Literal ' . $name, fn() => same('BEGIN' . $content . 'END', renderSource('{% extends "layout.html@test/provider" %}{% block content %}' . $content . '{% endblock %}')));
	}
	test('Repeated and compact yields', function () use ($root) {
		writeTemplate($root, 'repeat.html', 'A{%yieldcontent%}B{% yield content %}C{% yield  content%}D');
		same('A$1B$1C$1D', renderSource('{% extends "repeat.html@app" %}{% block content %}$1{% endblock %}'));
	});
	test('Hyphenated and numeric block names', function () use ($root) {
		writeTemplate($root, 'block-names.html', '{% yield page-scripts %}{% yield 123 %}');
		same('AB', renderSource('{% extends "block-names.html@app" %}{% block page-scripts %}A{% endblock %}{% block 123 %}B{% endblock %}'));
	});
	test('Ordered yield cascade remains compatible', function () use ($root) {
		writeTemplate($root, 'cascade.html', '[{% yield first %}]');
		same('[AB$1]', renderSource('{% extends "cascade.html@app" %}{% block first %}A{% yield second %}{% endblock %}{% block second %}B$1{% endblock %}'));
	});
	test('Multi-level cross-layer inheritance', function () use ($root) {
		writeTemplate($root, 'base.html', '<html>{% yield body %}</html>', 'provider');
		writeTemplate($root, 'middle.html', '{% extends "base.html@test/provider" %}{% block body %}<main>{% yield inner %}</main>{% endblock %}');
		same('<html><main>$1\\\\</main></html>', renderSource('{% extends "middle.html@app" %}{% block inner %}$1\\\\{% endblock %}'));
	});
	test('Duplicate block rejected', fn() => raises(fn() => renderSource('{% extends "layout.html@test/provider" %}{% block content %}A{% endblock %}{% block content %}B{% endblock %}'), 'Duplicate block'));
	test('Orphan block rejected', fn() => raises(fn() => renderSource('{% extends "layout.html@test/provider" %}{% block orphan %}A{% endblock %}'), 'not yielded'));
	test('Missing block rejected', fn() => raises(fn() => renderSource('{% extends "layout.html@test/provider" %}'), 'Missing child blocks'));
	test('Circular inheritance rejected', function () use ($root) {
		writeTemplate($root, 'cycle-a.html', '{% extends "cycle-b.html@app" %}');
		writeTemplate($root, 'cycle-b.html', '{% extends "cycle-a.html@app" %}');
		raises(fn() => engine()->renderToString('cycle-a.html@app'), 'Circular inheritance');
	});
	test('Inheritance limit enforced', function () use ($root) {
		for ($i=0; $i<66; $i++) { writeTemplate($root, "depth-$i.html", $i === 65 ? 'end' : '{% extends "depth-' . ($i+1) . '.html@app" %}'); }
		raises(fn() => engine()->renderToString('depth-0.html@app'), 'Inheritance depth exceeded');
	});
	test('Include source inserted literally with shared scope', function () use ($root) {
		writeTemplate($root, 'partial.html', '$1\\\\ {{ $v }}', 'provider');
		same('[$1\\\\ 7]', renderSource('[{% include "partial.html@test/provider" %}]', ['v' => 7]));
	});
	test('Nested and repeated includes', function () use ($root) {
		writeTemplate($root, 'leaf.html', 'L');
		writeTemplate($root, 'branch.html', '{% include "leaf.html@app" %}{% include "leaf.html@app" %}');
		same('LLLL', renderSource('{% include "branch.html@app" %}{% include "branch.html@app" %}'));
	});
	test('Commented missing references never loaded', fn() => same('ok', renderSource('{# {% extends "missing@app" %} {# {% include "missing@app" %} #} #}ok')));
	test('Unused child source is not a phantom dependency', function () use ($root) {
		writeTemplate($root, 'unused-child.html', '{% extends "layout.html@test/provider" %}{% include "missing@app" %}{% block content %}ok{% endblock %}');
		$e = engine(); same('BEGINokEND', $e->renderToString('unused-child.html@app')); same('BEGINokEND', $e->renderToString('unused-child.html@app'));
	});
	test('Whitespace variants of extends and include', function () use ($root) {
		writeTemplate($root, 'white-leaf.html', 'L');
		same('BEGINLEND', renderSource("{%\textends \"layout.html@test/provider\" %}{% block content %}{%\nINCLUDE \"white-leaf.html@app\" %}{% endblock %}"));
	});
	test('Circular include rejected', function () use ($root) {
		writeTemplate($root, 'include-a.html', '{% include "include-b.html@app" %}');
		writeTemplate($root, 'include-b.html', '{% include "include-a.html@app" %}');
		raises(fn() => engine()->renderToString('include-a.html@app'), 'Circular include');
	});
	test('Include depth boundary', function () use ($root) {
		for ($i=0; $i<18; $i++) { writeTemplate($root, "include-depth-$i.html", $i === 17 ? 'leaf' : '{% include "include-depth-' . ($i+1) . '.html@app" %}'); }
		raises(fn() => engine()->renderToString('include-depth-0.html@app'), 'Include depth exceeded');
		same('leaf', engine()->renderToString('include-depth-1.html@app'));
	});
	test('Runtime include renders the reference an expression yields, with shared scope', function () use ($root) {
		writeTemplate($root, 'runtime-partial.html', '{{ $v }}{% set $w = 2 %}', 'provider');
		same('[7]2', renderSource('[{% include $ref %}]{{ $w }}', ['ref' => 'runtime-partial.html@test/provider', 'v' => 7]));
	});
	test('Runtime include in a loop picks each template when it runs', function () use ($root) {
		writeTemplate($root, 'runtime-a.html', 'A:{{ $block["text"] }}');
		writeTemplate($root, 'runtime-b.html', 'B:{{ $block["text"] }}', 'provider');
		$blocks = [['tpl' => 'runtime-a.html@app', 'text' => 'x'], ['tpl' => 'runtime-b.html@test/provider', 'text' => 'y'], ['tpl' => 'runtime-a.html@app', 'text' => 'z']];
		same('[A:x][B:y][A:z]', renderSource('{% foreach ($blocks as $block) %}[{% include $block["tpl"] %}]{% endforeach %}', ['blocks' => $blocks]));
	});
	test('Parenthesized runtime include expression may start with a string literal', function () use ($root) {
		writeTemplate($root, 'runtime-hero.html', 'HERO');
		same('HERO', renderSource('{% include ("runtime-" . $type . ".html@app") %}', ['type' => 'hero']));
	});
	test('Runtime include sees a changed partial on a warm render and stays out of the caller manifest', function () use ($root) {
		$path = writeTemplate($root, 'runtime-fresh.html', 'one');
		writeTemplate($root, 'runtime-caller.html', '[{% include $ref %}]');
		$e = engine(); $data = ['ref' => 'runtime-fresh.html@app'];
		same('[one]', $e->renderToString('runtime-caller.html@app', $data));
		file_put_contents($path, 'two updated'); same('[two updated]', $e->renderToString('runtime-caller.html@app', $data));
		$manifest = json_decode(file_get_contents(callPrivate($e, 'cacheFileName', 'runtime-caller.html', 'app') . '.meta.json'), true);
		same(1, count($manifest['dependencies']));
	});
	test('Runtime partial sees a changed quoted include of its own on a warm render', function () use ($root) {
		$inner = writeTemplate($root, 'runtime-inner.html', 'one', 'provider');
		writeTemplate($root, 'runtime-outer.html', '<{% include "runtime-inner.html@test/provider" %}>');
		writeTemplate($root, 'runtime-outer-caller.html', '[{% include $ref %}]');
		$e = engine(); $data = ['ref' => 'runtime-outer.html@app'];
		same('[<one>]', $e->renderToString('runtime-outer-caller.html@app', $data));
		file_put_contents($inner, 'two updated'); same('[<two updated>]', $e->renderToString('runtime-outer-caller.html@app', $data));
		$manifest = json_decode(file_get_contents(callPrivate($e, 'cacheFileName', 'runtime-outer.html', 'app') . '.meta.json'), true);
		same(2, count($manifest['dependencies']));
	});
	test('Dynamic view variables run once per render however many runtime includes run', function () use ($root, $layers) {
		CountingProvider::$staticCalls = 0;
		$app = new App($layers, ['vars' => ['counter' => ['type' => 'dynamic', 'source' => CountingProvider::class . '::value']]]);
		writeTemplate($root, 'runtime-counter.html', '{{ $counter }}');
		writeTemplate($root, 'runtime-counter-caller.html', '{% foreach ([1, 2, 3] as $i) %}[{% include $ref %}]{% endforeach %}');
		ob_start(); engine(app: $app)->render('runtime-counter-caller.html@app', ['ref' => 'runtime-counter.html@app']);
		same('[1][1][1]', ob_get_clean()); same(1, CountingProvider::$staticCalls);
	});
	test('Runtime include of an invalid reference fails when it runs, not when it compiles', function () use ($root) {
		writeTemplate($root, 'runtime-bad.html', '{% if $go %}{% include $ref %}{% endif %}ok');
		$e = engine(); same('ok', $e->renderToString('runtime-bad.html@app', ['go' => false, 'ref' => 'absent.html@app']));
		raises(fn() => $e->renderToString('runtime-bad.html@app', ['go' => true, 'ref' => 'absent.html@app']), 'not found');
		raises(fn() => $e->renderToString('runtime-bad.html@app', ['go' => true, 'ref' => 'no-layer.html']), 'must contain', InvalidArgumentException::class);
	});
	test('Runtime partial may extend a layout', function () use ($root) {
		writeTemplate($root, 'runtime-child.html', '{% extends "layout.html@test/provider" %}{% block content %}P{% endblock %}');
		same('[BEGINPEND]', renderSource('[{% include $ref %}]', ['ref' => 'runtime-child.html@app']));
	});
	test('Runtime include may include its own template', function () use ($root) {
		// foreach iterates the children it read first, so reassigning $node in the shared scope is safe.
		writeTemplate($root, 'runtime-tree.html', '{% foreach ($node["children"] as $node) %}({{ $node["name"] }}{% include $tree %}){% endforeach %}');
		$node = ['children' => [['name' => 'a', 'children' => [['name' => 'c', 'children' => []]]], ['name' => 'b', 'children' => []]]];
		same('(a(c))(b)', engine()->renderToString('runtime-tree.html@app', ['node' => $node, 'tree' => 'runtime-tree.html@app']));
	});
	test('Include with an unclosed quote stays literal', fn() => same('{% include "absent.html@app %}{% include  "absent.html@app %}', renderSource('{% include "absent.html@app %}{% include  "absent.html@app %}')));

	$badRefs = [
		'Missing layer separator' => ['file.html', 'must contain', InvalidArgumentException::class],
		'Empty path' => ['@app', 'Invalid template ref', InvalidArgumentException::class],
		'Empty layer' => ['file@', 'Invalid template ref', InvalidArgumentException::class],
		'Unknown layer' => ['file@unknown', 'Unknown layer', RuntimeException::class],
		'Missing source' => ['absent@app', 'not found', RuntimeException::class],
		'NUL in reference' => ["bad\0name@app", 'Invalid template ref', InvalidArgumentException::class],
	];
	foreach ($badRefs as $name => [$ref, $message, $exception]) { test($name, fn() => raises(fn() => engine()->renderToString($ref), $message, $exception)); }
	test('Directory traversal rejected', function () use ($root) {
		file_put_contents($root . '/outside.html', 'private');
		raises(fn() => engine()->renderToString('../outside.html@app'), 'Illegal path escape');
	});
	test('Non-regular template rejected', function () use ($root) { mkdir($root . '/templates/directory'); raises(fn() => engine()->renderToString('directory@app'), 'not a regular file'); });
	test('Last at-sign and leading slash normalization', function () use ($root) { writeTemplate($root, 'a@b.html', 'ok'); same('ok', engine()->renderToString('/a@b.html@app')); });

	// Stat-preserving edits of equal length are intentionally not claimed to be detectable.
	test('Warm cache checks backwards mtime changes', function () use ($root) {
		$path = writeTemplate($root, 'fresh.html', 'before'); touch($path, time()-60);
		$e = engine(); same('before', $e->renderToString('fresh.html@app'));
		file_put_contents($path, 'after!'); touch($path, time()-120);
		same('after!', $e->renderToString('fresh.html@app'));
		same('after!', engine()->renderToString('fresh.html@app'));
	});
	test('Warm cache detects size change with same mtime', function () use ($root) {
		$path = writeTemplate($root, 'size.html', 'one'); $mtime = filemtime($path);
		$e = engine(); same('one', $e->renderToString('size.html@app'));
		file_put_contents($path, 'two longer'); touch($path, $mtime);
		same('two longer', $e->renderToString('size.html@app'));
	});
	test('Nested dependency changes invalidate root', function () use ($root) {
		$path = writeTemplate($root, 'nested-change.html', 'one');
		writeTemplate($root, 'nested-parent.html', '{% include "nested-change.html@app" %}');
		$e = engine(); same('one', $e->renderToString('nested-parent.html@app'));
		file_put_contents($path, 'two updated'); same('two updated', $e->renderToString('nested-parent.html@app'));
	});
	test('Parent layout changes invalidate child', function () use ($root) {
		$path = writeTemplate($root, 'mutable-layout.html', 'A{% yield body %}');
		writeTemplate($root, 'mutable-child.html', '{% extends "mutable-layout.html@app" %}{% block body %}B{% endblock %}');
		$e = engine(); same('AB', $e->renderToString('mutable-child.html@app'));
		file_put_contents($path, 'NEW{% yield body %}'); same('NEWB', $e->renderToString('mutable-child.html@app'));
	});
	test('Deleted source never silently serves cache', function () use ($root) {
		$path = writeTemplate($root, 'deleted.html', 'one'); $e = engine(); $e->renderToString('deleted.html@app'); unlink($path);
		raises(fn() => $e->renderToString('deleted.html@app'), 'not found');
	});
	test('Changed compile options get distinct cache identities', function () use ($root) {
		writeTemplate($root, 'options.html', '{? echo "php"; ?}<!-- hide -->A  B');
		same('php<!-- hide -->A  B', engine()->renderToString('options.html@app'));
		same('A B', engine(['allow_php_tags' => false, 'remove_html_comments' => true, 'trim_whitespace' => true])->renderToString('options.html@app'));
		same('php<!-- hide -->A  B', engine()->renderToString('options.html@app'));
	});
	test('Service options override cfg options', fn() => same('', (function () use ($root) { writeTemplate($root, 'override.html', '{? echo "php"; ?}'); return engine(['allow_php_tags' => true], ['allow_php_tags' => false])->renderToString('override.html@app'); })()));
	test('Layer directory changes get distinct identities', function () use ($root, $class) {
		writeTemplate($root, 'same.html', 'APP'); writeTemplate($root, 'same.html', 'PROVIDER', 'provider');
		same('APP', (new $class(new App(['app' => $root . '/templates'])))->renderToString('same.html@app'));
		same('PROVIDER', (new $class(new App(['app' => $root . '/provider'])))->renderToString('same.html@app'));
	});
	test('Locale charset changes get distinct identities', function () use ($root, $layers) {
		writeTemplate($root, 'charset.html', '{{ $value }}');
		$latin = new App($layers); $latin->cfg = new Cfg(['locale' => ['language' => 'da', 'charset' => 'ISO-8859-1']] + $latin->cfg->toArray());
		same("\u{FFFD}", engine()->renderToString('charset.html@app', ['value' => "\xFF"]));
		same("\xFF", engine(app: $latin)->renderToString('charset.html@app', ['value' => "\xFF"]));
		same("\u{FFFD}", engine()->renderToString('charset.html@app', ['value' => "\xFF"]));
	});
	test('Corrupt manifest rebuilt without evaluating its content', function () use ($root) {
		writeTemplate($root, 'manifest.html', 'ok'); $e = engine(); $e->renderToString('manifest.html@app');
		$base = callPrivate($e, 'cacheFileName', 'manifest.html', 'app');
		file_put_contents($base . '.meta.json', '<?php throw new Exception("executed");');
		same('ok', engine()->renderToString('manifest.html@app'));
		same(true, is_array(json_decode(file_get_contents($base . '.meta.json'), true)));
	});
	test('Manifest traversal generation rejected', function () use ($root) {
		writeTemplate($root, 'manifest-path.html', 'ok'); $e = engine(); $e->renderToString('manifest-path.html@app');
		$base = callPrivate($e, 'cacheFileName', 'manifest-path.html', 'app');
		$manifest = json_decode(file_get_contents($base . '.meta.json'), true); $manifest['generation'] = '../../outside';
		file_put_contents($base . '.meta.json', json_encode($manifest));
		same('ok', engine()->renderToString('manifest-path.html@app'));
	});
	test('Missing compiled generation rebuilt', function () use ($root) {
		writeTemplate($root, 'artifact.html', 'ok'); $e = engine(); $file = callPrivate($e, 'compile', 'artifact.html@app'); unlink($file);
		same('ok', $e->renderToString('artifact.html@app'));
	});
	test('Warm renders do not rewrite artifacts', function () use ($root) {
		writeTemplate($root, 'stable.html', 'ok'); $e = engine(); $file = callPrivate($e, 'compile', 'stable.html@app');
		$base = callPrivate($e, 'cacheFileName', 'stable.html', 'app'); $manifest = $base . '.meta.json';
		touch($file, 1000000000); touch($manifest, 1000000000); clearstatcache();
		same('ok', $e->renderToString('stable.html@app')); same('ok', engine()->renderToString('stable.html@app'));
		clearstatcache(); same(1000000000, filemtime($file)); same(1000000000, filemtime($manifest));
	});
	test('Content-addressed generations change on output changes', function () use ($root) {
		$path = writeTemplate($root, 'generations.html', 'before'); $e = engine(); $first = callPrivate($e, 'compile', 'generations.html@app');
		file_put_contents($path, 'after longer'); $second = callPrivate($e, 'compile', 'generations.html@app');
		same(false, $first === $second); same(true, is_file($first)); same(true, is_file($second));
		same('after longer', $e->renderToString('generations.html@app'));
	});
	test('Disabled cache recompiles equal-metadata source edits', function () use ($root) {
		$path = writeTemplate($root, 'disabled.html', 'A'); $mtime = filemtime($path); $e = engine(['cache_enabled' => false]);
		same('A', $e->renderToString('disabled.html@app')); file_put_contents($path, 'B'); touch($path, $mtime);
		same('B', $e->renderToString('disabled.html@app'));
	});
	test('Cache directory created lazily', function () use ($root) {
		$e = engine(); $reflection = new ReflectionProperty($e, 'cacheDir'); $reflection->setValue($e, $root . '/new/cache');
		writeTemplate($root, 'new-cache.html', 'ok'); same('ok', $e->renderToString('new-cache.html@app'));
		same(true, is_dir($root . '/new/cache'));
	});

	$symlink = $root . '/templates/link.html';
	$symlinkEscape = 'Symlink escape rejected';
	$symlinkRetarget = 'Warm symlink retarget detected';
	if (function_exists('symlink') && @symlink($root . '/outside.html', $symlink)) {
		test($symlinkEscape, fn() => raises(fn() => engine()->renderToString('link.html@app'), 'Illegal path escape'));
		test($symlinkRetarget, function () use ($root, $symlink) {
			unlink($symlink); writeTemplate($root, 'link-a.html', 'A'); writeTemplate($root, 'link-b.html', 'B');
			symlink($root . '/templates/link-a.html', $symlink); $e = engine(); same('A', $e->renderToString('link.html@app'));
			unlink($symlink); symlink($root . '/templates/link-b.html', $symlink); same('B', $e->renderToString('link.html@app'));
			unlink($symlink); symlink($root . '/outside.html', $symlink);
			raises(fn() => $e->renderToString('link.html@app'), 'Illegal path escape');
		});
	} else {
		foreach ([$symlinkEscape, $symlinkRetarget] as $name) { skip($name, 'PHP cannot create a symlink here'); }
	}

	// Optional transformations must not edit embedded programming languages or attributes.
	$opt = ['trim_whitespace' => true, 'remove_html_comments' => true];
	test('Whitespace in PHP strings survives', fn() => same('A  B', renderSource('{{ "A  B" }}', [], $opt)));
	test('Whitespace in native PHP line comments survives', fn() => same('OK', renderSource("<?php // keep newline\necho 'OK'; ?>", [], $opt)));
	test('Heredoc and nowdoc whitespace survives', function () use ($opt) {
		$source = <<<'TPL'
<?php $text = <<<'TEXT'
A  B
  C
TEXT;
echo $text; ?>
TPL;
		same("A  B\n  C", renderSource($source, [], $opt));
	});
	test('HTML comments inside PHP strings survive', fn() => same('<!-- keep -->', renderSource('{? echo "<!-- keep -->"; ?}', [], $opt)));
	test('Quoted attributes preserve meaningful spaces and greater-than signs', fn() => same('<div title="A  >  B" data-v="x  y">a b</div>', renderSource('<div title="A  >  B" data-v="x  y">a  b</div>', [], $opt)));
	foreach (['pre', 'code', 'textarea', 'script', 'style'] as $tag) {
		test('Sensitive element preserved ' . $tag, fn() => same("<$tag>A  B\n<!-- keep -->\n</$tag>", renderSource("<$tag>A  B\n<!-- keep -->\n</$tag>", [], $opt)));
	}
	test('Sensitive tag spanning PHP survives', fn() => same('<script>A  X  B</script>', renderSource('<script>A  {{ "X" }}  B</script>', [], $opt)));
	test('Unclosed sensitive tag is preserved to EOF', fn() => same('<textarea>A  B', renderSource('<textarea>A  B', [], $opt)));
	test('Ordinary comment removed and conditional preserved', fn() => same('A<!--[if IE]>keep<![endif]-->B', renderSource('A<!-- ordinary --><!--[if IE]>keep<![endif]-->B', [], $opt)));
	test('Unclosed ordinary comment is preserved conservatively', fn() => same('A<!-- open  text', renderSource('A<!-- open  text', [], $opt)));

	test('Data precedence and dynamic providers rerun for every render', function () use ($root, $layers) {
		CountingProvider::$staticCalls = 0;
		$app = new App($layers, ['vars' => [
			'app_name' => ['type' => 'static', 'source' => 'Scoped app'],
			'counter' => ['type' => 'dynamic', 'source' => CountingProvider::class . '::value'],
		]]);
		writeTemplate($root, 'vars.html', '{{ $app_name }}:{{ $counter }}'); $e = engine(app: $app);
		same('Scoped app:1', $e->renderToString('vars.html@app'));
		same('Controller:2', $e->renderToString('vars.html@app', ['app_name' => 'Controller']));
		same('Scoped app:99', $e->renderToString('vars.html@app', ['counter' => 99]));
		same(3, CountingProvider::$staticCalls);
	});
	test('Instance providers are not silently memoized', function () use ($root, $layers) {
		CountingProvider::$constructions = 0; $app = new App($layers, ['vars' => ['v' => ['type' => 'dynamic', 'source' => ['class' => CountingProvider::class, 'method' => 'instance']]]]);
		writeTemplate($root, 'instance.html', '{{ $v }}'); $e = engine(app: $app);
		same('1', $e->renderToString('instance.html@app')); same('2', $e->renderToString('instance.html@app'));
	});
	test('Service providers use the current registered instance', function () use ($root, $layers) {
		$app = new App($layers, ['vars' => ['v' => ['type' => 'dynamic', 'source' => ['service' => 'counter', 'method' => 'next']]]]); $app->services['counter'] = new CountingProvider();
		writeTemplate($root, 'service.html', '{{ $v }}'); $e = engine(app: $app);
		same('1', $e->renderToString('service.html@app')); same('2', $e->renderToString('service.html@app'));
	});
	test('Path-scoped include and exclude rules stay dynamic', function () use ($root, $layers) {
		$app = new App($layers, ['vars' => ['v' => ['type' => 'static', 'source' => 'YES', 'include' => ['/admin/*'], 'exclude' => ['/admin/private']]]]);
		writeTemplate($root, 'scoped.html', '{{ $v ?? "NO" }}'); $e = engine(app: $app);
		same('YES', $e->renderToString('scoped.html@app')); $app->request->path='/admin/private'; same('NO', $e->renderToString('scoped.html@app'));
		$app->request->path='/public'; same('NO', $e->renderToString('scoped.html@app'));
	});
	test('Existing helper names and URL output preserved', function () use ($layers) {
		$e = engine(app: new App($layers)); $globals = callPrivate($e, 'buildGlobals');
		$keys = ['app_name','base_url','public_root_url','language','charset','marketing_scripts','csrf_protection','honeypot_protection','form_action_switching','captcha_protection','env','txt','dt','dtLocal','dtNow','dtMonth','dtWeekday','url','asset','hasService','hasPackage','csrfField','captchaField','captchaUrl','currentPath','icon','hasIcon','auth','role'];
		same($keys, array_keys($globals)); same('https://example.test/base/search?q=a+b', $globals['url']('/search', ['q'=>'a b']));
		same('https://example.test/base/assets/a.css?v=v1', $globals['asset']('/assets/a.css'));
		same('https://example.test/base/a.css?a=1&v=v2', $globals['asset']('a.css?a=1','v2'));
		same('https://cdn.test/a.css', $globals['asset']('https://cdn.test/a.css'));
		same('', $globals['csrfField']()); same('', $globals['captchaField']()); same('', $globals['captchaUrl']()); same(false, $globals['hasIcon']('missing'));
		raises(fn()=> $globals['icon']('missing'), 'Icon service not available');
		raises(fn()=> $globals['txt']('key','file'), 'Text service not available');
		raises(fn()=> $globals['auth']('check'), 'Auth service not available');
		raises(fn()=> $globals['role']('rank'), 'Role service not available');
	});
	test('Text helper reads the app layer when the layer is omitted or null', function () use ($layers) {
		// Same signature as CitOmni\Infrastructure\Service\Txt::get(): a non-nullable layer with an 'app' default.
		$txt = new class {
			public array $calls = [];
			public function get(string $key, string $file, string $layer = 'app', string $default = '', array $vars = []): string { $this->calls[] = [$key, $file, $layer, $default, $vars]; return $default; }
		};
		$app = new App($layers); $app->services['txt'] = $txt; $globals = callPrivate(engine(app: $app), 'buildGlobals');
		same('', $globals['txt']('key', 'file'));
		same('Hello guest', $globals['txt']('greeting', 'homepage', null, 'Hello guest'));
		same('Hi', $globals['txt']('welcome', 'homepage', 'citomni/authenticate', 'Hi', ['NAME' => 'Ann']));
		same([['key', 'file', 'app', '', []], ['greeting', 'homepage', 'app', 'Hello guest', []], ['welcome', 'homepage', 'citomni/authenticate', 'Hi', ['NAME' => 'Ann']]], $txt->calls);
	});
	test('Captcha helpers share one challenge and respect the protection flag', function () use ($layers) {
		$captcha = new class {
			public bool $enabled = true; public int $issued = 0;
			public function isEnabled(): bool { return $this->enabled; }
			public function htmlField(): string { $this->issued++; return '<input type="hidden" name="captcha_id" value="00ff">'; }
			public function imagePath(): string { return '/captcha.png?id=00ff'; }
		};
		$app = new App($layers); $app->services['captcha'] = $captcha; $globals = callPrivate(engine(app: $app), 'buildGlobals');
		same('<input type="hidden" name="captcha_id" value="00ff">', $globals['captchaField']());
		same('https://example.test/base/captcha.png?id=00ff', $globals['captchaUrl']());
		$captcha->enabled = false; same('', $globals['captchaField']()); same('', $globals['captchaUrl']()); same(1, $captcha->issued);
	});
	test('Template scope has the engine and no engine locals', fn() => same('app:none', renderSource('{{ isset($this->app) ? "app" : "none" }}:{{ isset($ref) || isset($data) || isset($vars) || isset($file) ? "leak" : "none" }}', ['this' => 'X'])));
	test('Controller keys ref, data, vars and file reach the template', function () use ($root) {
		writeTemplate($root, 'engine-names.html', '{{ $ref }}{{ $data }}{{ $vars }}{{ $file }}');
		$data = ['ref' => 'R', 'data' => 'D', 'vars' => 'V', 'file' => 'F']; $e = engine();
		same('RDVF', $e->renderToString('engine-names.html@app', $data));
		ob_start(); $e->render('engine-names.html@app', $data); same('RDVF', ob_get_clean());
	});
	test('Template variables do not change the escape charset', fn() => same("ISO-8859-1:\u{FFFD}\u{FFFD}", renderSource('{{ $charset }}:{{ $value }}{% set $charset = "ISO-8859-1" %}{{ $value }}', ['value' => "\xFF", 'charset' => 'ISO-8859-1'])));
	test('render() output equals renderToString()', function () use ($root) {
		writeTemplate($root, 'output.html', '<p>{{ $value }}</p>'); $e = engine(); ob_start(); $e->render('output.html@app', ['value'=>'x']); $output = ob_get_clean();
		same($e->renderToString('output.html@app', ['value'=>'x']), $output);
	});
	test('String rendering cleans output buffer on template exception', function () use ($root) {
		writeTemplate($root, 'exception.html', '<?php echo "partial"; throw new RuntimeException("test error"); ?>'); $level=ob_get_level();
		raises(fn()=>engine()->renderToString('exception.html@app'), 'test error'); same($level, ob_get_level());
	});
	test('Debug comment cannot be closed by variable payload', function () use ($root, $layers) {
		$app = new App($layers); $app->request->query['_viewvars']='1'; writeTemplate($root, 'debug.html', 'body'); $e = engine(app:$app);
		ob_start(); $e->render('debug.html@app',['payload'=>'--><script>alert(1)</script><!-- --!><script>alert(2)</script>']); $out=ob_get_clean();
		same(1, substr_count($out, '<!--')); same(1, substr_count($out, '-->')); same(false, str_contains($out, '--!>')); same(false, str_contains($out, '<script>'));  same(true, str_ends_with($out, 'body'));
		same('body', $e->renderToString('debug.html@app'));
	});

	test('Debug normalization handles repeated and cyclic objects', function () use ($root, $layers) {
		$app = new App($layers); $app->request->query['_viewvars']='1'; writeTemplate($root, 'debug-object.html', 'body');
		$object = new stdClass(); $object->self=$object; $e=engine(app:$app);
		ob_start(); $e->render('debug-object.html@app',['a'=>$object,'b'=>$object]); $out=ob_get_clean();
		same(true, str_contains($out,'(seen)')); same(true, str_ends_with($out,'body'));
	});
	test('Filesystem root is a valid configured layer root', function () use ($root, $class) {
		$path = writeTemplate($root, 'filesystem-root.html', 'root-ok');
		$absolute = realpath($path);
		if (DIRECTORY_SEPARATOR === '\\') {
			$volume = substr($absolute, 0, 3); $ref = substr($absolute, 3);
		} else { $volume = '/'; $ref = ltrim($absolute, '/'); }
		same('root-ok', (new $class(new App(['app'=>$volume])))->renderToString($ref . '@app'));
	});
	test('Failed publication preserves destination and removes temporary file', function () use ($root) {
		$destination = $root . '/publication-target'; mkdir($destination); file_put_contents($destination . '/previous', 'keep');
		raises(fn()=>callPrivate(engine(), 'writeCacheFile', $destination, 'new'), 'Cannot publish cache file');
		same('keep', file_get_contents($destination . '/previous'));
		same([], glob($destination . '.*.tmp'));
	});
	test('One snapshot per distinct logical dependency', function () use ($root) {
		writeTemplate($root, 'dedup-leaf.html', 'L');
		writeTemplate($root, 'dedup.html', str_repeat('{% include "dedup-leaf.html@app" %}', 8));
		$e = engine(); same('LLLLLLLL', $e->renderToString('dedup.html@app'));
		$base=callPrivate($e,'cacheFileName','dedup.html','app');
		$manifest=json_decode(file_get_contents($base . '.meta.json'), true);
		same(2, count($manifest['dependencies']));
	});
	test('Unchanged compiled bytes reuse the content-addressed generation', function () use ($root) {
		$path=writeTemplate($root,'same-bytes.html','{# first #}body'); $e=engine(); $first=callPrivate($e,'compile','same-bytes.html@app');
		file_put_contents($path,'{# a longer comment, with unchanged emitted output #}body');
		$second=callPrivate($e,'compile','same-bytes.html@app'); same($first,$second); same('body',$e->renderToString('same-bytes.html@app'));
	});

	test('Differential nested comment fuzz, 2000 deterministic inputs', function () use ($baseline, $layers) {
		$a=engine(); $b=new $baseline(new App($layers)); mt_srand(845);
		for ($i=0; $i<2000; $i++) { $s=''; for ($j=0;$j<mt_rand(1,80);$j++) { $s .= ['{#','#}','x','{','}','#',"\n"][mt_rand(0,6)]; } same(callPrivate($b,'removeTemplateComments',$s), callPrivate($a,'removeTemplateComments',$s)); }
	});
	test('Differential syntax compilation, complete grammar sample', function () use ($baseline, $layers) {
		$source = <<<'TPL'
{?= '$1' ?}{? $a = '\\'; ?}{{{ '$2' }}}{{ $a ?? '$0' }}{% set $b = '\1' %}
{% if ($b) %}x{% elseif !$a %}y{% else %}z{% endif %}
{% foreach ([1,2] as $i) %}{% continue 2; %}{% break; %}{% endforeach %}
{% block x %}body{% endblock %}{% yield x %}{% extends "base@app" %}
TPL;
		// The baseline escaped with $charset from template scope; the engine compiles in locale.charset, UTF-8 here.
		foreach ([true,false] as $allow) { same(str_replace('$charset ?? "UTF-8"', "'UTF-8'", callPrivate(new $baseline(new App($layers,['allow_php_tags'=>$allow])),'compileSyntax',$source)),callPrivate(engine(['allow_php_tags'=>$allow]),'compileSyntax',$source)); }
	});

	// Concurrent compilation and publication in worker processes (worker.php). Each phase starts
	// its workers, then creates the gate file they wait for, so they render at the same moment.
	// Workers load the engine under test and share an app root of their own below $root.
	$parallelPhases = [
		'cold' => ['Parallel cold cache: 16 workers compile and render one template at once', 16, true],
		'warm' => ['Parallel warm cache: 32 workers render the published generation', 32, true],
		'cache-disabled' => ['Parallel disabled cache: 8 workers recompile on every render', 8, false],
	];
	$parallelResult = 'Parallel writes leave one generation, one manifest, one lock and no temporary files';
	if (getenv('CITOMNI_TEST_PARALLEL') !== '1') {
		foreach ([...array_column($parallelPhases, 0), $parallelResult] as $name) { skip($name, 'set CITOMNI_TEST_PARALLEL=1 to run multi-process checks'); }
	} else {
		$parallelRoot = $root . '/parallel';
		foreach (['templates', 'provider', 'var/cache'] as $dir) { mkdir($parallelRoot . '/' . $dir, 0775, true); }
		writeTemplate($parallelRoot, 'parallel.html', '{% extends "parallel-layout.html@test/provider" %}{% block body %}{% include "parallel-partial.html@test/provider" %} [{{ $value }}]{% endblock %}');
		writeTemplate($parallelRoot, 'parallel-layout.html', '<html><main>{% yield body %}</main></html>', 'provider');
		writeTemplate($parallelRoot, 'parallel-partial.html', 'partial $1\\\\', 'provider');
		// Same php.ini as this process, as tests/run.php starts the suites, plus OPcache without
		// timestamp checks or update protection: a worker caches each generation it includes at
		// once and never rereads it, as an immutable generation allows.
		$iniArgs = match (true) {
			php_ini_loaded_file() !== false   => ['-c', php_ini_loaded_file()],
			php_ini_scanned_files() !== false => [],
			default                           => ['-n'],
		};
		$workerCommand = [
			PHP_BINARY, ...$iniArgs,
			'-d', 'opcache.enable_cli=1', '-d', 'opcache.validate_timestamps=0', '-d', 'opcache.file_update_protection=0',
			__DIR__ . '/worker.php', $parallelRoot, (new ReflectionClass($class))->getFileName(),
		];
		foreach ($parallelPhases as $phase => [$name, $count, $cache]) {
			test($name, function () use ($workerCommand, $parallelRoot, $phase, $count, $cache) {
				$gate = $parallelRoot . '/gate-' . $phase;
				$workers = [];
				for ($id = 0; $id < $count; $id++) {
					$process = proc_open([...$workerCommand, $gate, (string)$id, $cache ? '1' : '0'], [
						0 => ['pipe', 'r'],
						1 => ['pipe', 'w'],
						2 => ['file', 'php://stderr', 'w'],
					], $pipes);
					if (!is_resource($process)) {
						throw new RuntimeException('Cannot start worker ' . $id);
					}
					fclose($pipes[0]);
					$workers[$id] = [$process, $pipes[1]];
				}
				file_put_contents($gate, 'go');
				$failures = [];
				foreach ($workers as $id => [$process, $stdout]) {
					$output = trim((string)stream_get_contents($stdout));
					fclose($stdout);
					$exit = proc_close($process);
					if ($exit !== 0 || $output !== 'OK') {
						$failures[] = 'worker ' . $id . ' exited ' . $exit . ' with ' . var_export($output, true);
					}
				}
				if ($failures !== []) {
					throw new RuntimeException(implode('; ', $failures));
				}
			});
		}
		test($parallelResult, function () use ($parallelRoot) {
			$cache = $parallelRoot . '/var/cache';
			// Any compiler version, so the case also holds for an earlier engine under test.
			$generations = glob($cache . '/tpl_v*.php');
			$manifests = glob($cache . '/tpl_v*.meta.json');
			same(1, count($generations));
			same(1, count($manifests));
			same(1, count(glob($cache . '/tpl_v*.lock')));
			same([], glob($cache . '/*.tmp'));
			$manifest = json_decode(file_get_contents($manifests[0]), true, 512, JSON_THROW_ON_ERROR);
			same(true, str_contains(basename($generations[0]), $manifest['generation']));
			same(3, count($manifest['dependencies']));
		});
	}
} finally {
	removeTree($root);
}
// Summary line in the format tests/run.php parses.
echo $passed . ' passed, ' . $failed . ' failed' . ($skipped > 0 ? ', ' . $skipped . ' skipped' : '') . PHP_EOL;
exit($failed === 0 ? 0 : 1);
