<?php
/**
 * Token-level checks for bin/source-check.sh (CLI only, never shipped).
 *
 *   php bin/source-check.php guard    <files...>   ABSPATH guard is the first statement and exits
 *   php bin/source-check.php handlers <files...>   AJAX / admin-post handlers check a nonce and a capability
 *   php bin/source-check.php rest     <files...>   register_rest_route() has a real permission_callback
 *
 * Prints "level<TAB>file<TAB>line<TAB>message" per finding.
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

const NONCE_FUNCS = ['check_ajax_referer', 'check_admin_referer', 'wp_verify_nonce'];
const CAP_FUNCS = ['current_user_can', 'user_can', 'current_user_can_for_blog'];

function bp3d_sc_out($level, $file, $line, $msg)
{
	echo $level, "\t", $file, "\t", (int) $line, "\t", $msg, "\n";
}

/** Tokens without whitespace and comments. */
function bp3d_sc_tokens($file)
{
	$skip = [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG, T_INLINE_HTML];
	$out = [];
	$line = 1;
	foreach (token_get_all(file_get_contents($file)) as $t) {
		if (is_array($t)) {
			$line = $t[2];
			if (in_array($t[0], $skip, true)) {
				continue;
			}
			$out[] = [$t[0], $t[1], $line];
		} else {
			$out[] = [null, $t, $line];
		}
	}
	return $out;
}

function bp3d_sc_unquote($s)
{
	return preg_match('/^([\'"])(.*)\1$/s', $s, $m) ? stripcslashes($m[2]) : $s;
}

/** Index of the token closing the bracket opened at $i. */
function bp3d_sc_close($t, $i)
{
	$depth = 0;
	for ($n = count($t); $i < $n; $i++) {
		$s = $t[$i][1];
		if ('(' === $s || '[' === $s || '{' === $s || in_array($t[$i][0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true)) {
			$depth++;
		} elseif (')' === $s || ']' === $s || '}' === $s) {
			if (--$depth === 0) {
				return $i;
			}
		}
	}
	return $n - 1;
}

/** Name of the function called at token $i (handles namespaced names on PHP 7.4 and 8). */
function bp3d_sc_call_name($t, $i)
{
	if (!in_array($t[$i][0], [T_STRING, defined('T_NAME_FULLY_QUALIFIED') ? T_NAME_FULLY_QUALIFIED : -1, defined('T_NAME_QUALIFIED') ? T_NAME_QUALIFIED : -1], true)) {
		return null;
	}
	if (!isset($t[$i + 1]) || '(' !== $t[$i + 1][1]) {
		return null;
	}
	$prev = $i > 0 ? $t[$i - 1][0] : null;
	if (T_FUNCTION === $prev) {
		return null;
	}
	return strtolower(ltrim(substr(strrchr('\\' . $t[$i][1], '\\'), 1), '\\'));
}

function cmd_guard($files)
{
	foreach ($files as $file) {
		$t = bp3d_sc_tokens($file);
		$n = count($t);
		$i = 0;
		// namespace / use / declare must come before the guard.
		while ($i < $n && in_array($t[$i][0], [T_NAMESPACE, T_USE, T_DECLARE], true)) {
			$depth = 0;
			for (; $i < $n; $i++) {
				$s = $t[$i][1];
				if ('(' === $s) {
					$depth++;
				} elseif (')' === $s) {
					$depth--;
				} elseif (';' === $s && 0 === $depth) {
					$i++;
					break;
				}
			}
		}
		if ($i >= $n) {
			continue;
		}
		$code = '';
		for ($j = $i; $j < $n && $j < $i + 16; $j++) {
			$code .= $t[$j][1];
		}
		$code = strtolower($code);
		$abs = 'defined\([\'"]abspath[\'"]\)';
		if (preg_match("/^if\(!$abs\)\{?(exit|die)\b/", $code) || preg_match("/^$abs(\|\||or)(exit|die)\b/", $code)) {
			continue;
		}
		if (preg_match("/^if\(!$abs(\|\||&&|or|and)/", $code) || preg_match("/^if\(!$abs\)\{?return\b/", $code)) {
			bp3d_sc_out('error', $file, $t[$i][2], "ABSPATH guard must stand alone and exit: if (!defined('ABSPATH')) { exit; } (put any return condition on its own line after it)");
		} else {
			bp3d_sc_out('error', $file, $t[$i][2], "First statement is not the ABSPATH guard: put if (!defined('ABSPATH')) { exit; } first");
		}
	}
}

/** Functions and methods of a file: lowercase name => [start, end] token range of the body. */
function bp3d_sc_functions($t)
{
	$fns = [];
	for ($i = 0, $n = count($t); $i < $n; $i++) {
		if (T_FUNCTION !== $t[$i][0] || !isset($t[$i + 1]) || T_STRING !== $t[$i + 1][0]) {
			continue;
		}
		for ($j = $i + 2; $j < $n && '{' !== $t[$j][1] && ';' !== $t[$j][1]; $j++) {
		}
		if ($j < $n && '{' === $t[$j][1]) {
			$fns[strtolower($t[$i + 1][1])] = [$j, bp3d_sc_close($t, $j)];
		}
	}
	return $fns;
}

/** Whether a body calls one of $funcs, directly or through a function of the same file (one level). */
function bp3d_sc_calls($t, $fns, $range, $funcs, $depth = 1)
{
	for ($i = $range[0]; $i <= $range[1]; $i++) {
		$name = bp3d_sc_call_name($t, $i);
		if (null === $name) {
			continue;
		}
		if (in_array($name, $funcs, true)) {
			return true;
		}
		if ($depth > 0 && isset($fns[$name]) && bp3d_sc_calls($t, $fns, $fns[$name], $funcs, $depth - 1)) {
			return true;
		}
	}
	return false;
}

function cmd_handlers($files)
{
	foreach ($files as $file) {
		$t = bp3d_sc_tokens($file);
		$fns = null;
		for ($i = 0, $n = count($t); $i < $n; $i++) {
			if ('add_action' !== bp3d_sc_call_name($t, $i)) {
				continue;
			}
			$open = $i + 1;
			$close = bp3d_sc_close($t, $open);
			// Hook name: the first string of the first argument.
			$hook = null;
			$comma = null;
			for ($j = $open + 1, $depth = 0; $j < $close; $j++) {
				$s = $t[$j][1];
				if (in_array($s, ['(', '['], true)) {
					$depth++;
				} elseif (in_array($s, [')', ']'], true)) {
					$depth--;
				} elseif (',' === $s && 0 === $depth) {
					$comma = $j;
					break;
				} elseif (null === $hook && T_CONSTANT_ENCAPSED_STRING === $t[$j][0]) {
					$hook = bp3d_sc_unquote($s);
				}
			}
			if (null === $hook || null === $comma || !preg_match('/^(wp_ajax_|admin_post_)(nopriv_)?/', $hook, $m)) {
				continue;
			}
			$public = !empty($m[2]);
			// Callback: the last string of the second argument ('fn', [$this, 'm'], 'Class::m').
			$cb = null;
			for ($j = $comma + 1, $depth = 0; $j < $close; $j++) {
				$s = $t[$j][1];
				if (in_array($s, ['(', '['], true)) {
					$depth++;
				} elseif (in_array($s, [')', ']'], true)) {
					$depth--;
				} elseif (',' === $s && 0 === $depth) {
					break;
				} elseif (T_CONSTANT_ENCAPSED_STRING === $t[$j][0]) {
					$cb = bp3d_sc_unquote($s);
				}
			}
			$line = $t[$i][2];
			if (null === $cb) {
				bp3d_sc_out('warning', $file, $line, "$hook: callback is not a named function or method; check its nonce and capability by hand");
				continue;
			}
			$name = substr(strrchr(':' . $cb, ':'), 1);
			$key = strtolower($name);
			if (null === $fns) {
				$fns = bp3d_sc_functions($t);
			}
			if (!isset($fns[$key])) {
				bp3d_sc_out('warning', $file, $line, "$hook: handler $name() is not in this file; check its nonce and capability by hand");
				continue;
			}
			if (!bp3d_sc_calls($t, $fns, $fns[$key], NONCE_FUNCS)) {
				bp3d_sc_out('error', $file, $line, "$hook: handler $name() verifies no nonce (check_ajax_referer / check_admin_referer / wp_verify_nonce)");
			}
			if (!$public && !bp3d_sc_calls($t, $fns, $fns[$key], CAP_FUNCS)) {
				bp3d_sc_out('error', $file, $line, "$hook: handler $name() checks no capability (current_user_can); a nonce is not authorization");
			}
		}
	}
}

function cmd_rest($files)
{
	foreach ($files as $file) {
		$t = bp3d_sc_tokens($file);
		for ($i = 0, $n = count($t); $i < $n; $i++) {
			if ('register_rest_route' !== bp3d_sc_call_name($t, $i)) {
				continue;
			}
			$close = bp3d_sc_close($t, $i + 1);
			$has = false;
			for ($j = $i + 2; $j < $close; $j++) {
				if (T_CONSTANT_ENCAPSED_STRING !== $t[$j][0] || 'permission_callback' !== bp3d_sc_unquote($t[$j][1])) {
					continue;
				}
				$has = true;
				$value = isset($t[$j + 2]) && T_DOUBLE_ARROW === $t[$j + 1][0] ? $t[$j + 2] : null;
				if ($value && T_CONSTANT_ENCAPSED_STRING === $value[0] && '__return_true' === bp3d_sc_unquote($value[1])) {
					bp3d_sc_out('error', $file, $t[$j][2], "REST route permission_callback is __return_true; check a capability or the post's visibility");
				}
			}
			if (!$has) {
				bp3d_sc_out('error', $file, $t[$i][2], 'register_rest_route() without a permission_callback in the call');
			}
		}
	}
}

$cmd = isset($argv[1]) ? $argv[1] : '';
$files = array_slice($argv, 2);
switch ($cmd) {
	case 'guard':
		cmd_guard($files);
		break;
	case 'handlers':
		cmd_handlers($files);
		break;
	case 'rest':
		cmd_rest($files);
		break;
	default:
		fwrite(STDERR, "usage: php bin/source-check.php guard|handlers|rest <files...>\n");
		exit(2);
}
