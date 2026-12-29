#!/usr/bin/env php
<?php
/**
 * Build index.min.php from index.php (CSS/JS/HTML/PHP comment minification).
 *
 * Usage (from repo root):
 *   php scripts/build-min.php
 *   php scripts/build-min.php --check   # exit 1 if index.min.php is stale
 */

declare(strict_types=1);

// The repo may be cloned into a web root: never run this over HTTP.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$repoRoot = dirname(__DIR__);
$sourcePath = $repoRoot . '/index.php';
$outputPath = $repoRoot . '/index.min.php';
$checkOnly = in_array('--check', $argv ?? [], true);

if (!is_readable($sourcePath)) {
    fwrite(STDERR, "Source not found: {$sourcePath}\n");
    exit(1);
}

function minifyCss(string $css): string
{
    $css = preg_replace('!/\*.*?\*/!s', '', $css) ?? $css;
    $css = preg_replace('/\s+/', ' ', $css) ?? $css;
    $css = preg_replace('/\s*([{}:;,>+~])\s*/', '$1', $css) ?? $css;
    return trim($css);
}

function minifyJs(string $js): string
{
    $js = preg_replace('#/\*[\s\S]*?\*/#', '', $js) ?? $js;
    $js = preg_replace('#^\s*//.*$#m', '', $js) ?? $js;

    $protected = [];
    $n = 0;
    $js = protectJsRegexAndStrings($js, $protected, $n);

    $js = preg_replace('/\s+/', ' ', $js) ?? $js;
    $js = preg_replace('/\s*([{}();,:=\[\]?&|+\-*\/<>!])\s*/', '$1', $js) ?? $js;

    return strtr(trim($js), $protected);
}

/**
 * Preserve string and regex literals before operator/whitespace minification.
 */
function protectJsRegexAndStrings(string $js, array &$protected, int &$n): string
{
    $out = '';
    $len = strlen($js);
    $i = 0;

    while ($i < $len) {
        $c = $js[$i];

        if ($c === '"' || $c === "'") {
            $start = $i;
            $i++;
            while ($i < $len) {
                if ($js[$i] === '\\') {
                    $i += 2;
                    continue;
                }
                if ($js[$i] === $c) {
                    $i++;
                    break;
                }
                $i++;
            }
            $key = '___JSLIT' . ($n++) . '___';
            $protected[$key] = substr($js, $start, $i - $start);
            $out .= $key;
            continue;
        }

        if ($c === '/' && $i + 1 < $len && $js[$i + 1] !== '/' && $js[$i + 1] !== '*') {
            $trimmed = rtrim($out);
            $isRegex = $trimmed === ''
                || preg_match('/[{(\[=:;,!&|?+\-*~%<>]$/', $trimmed)
                || preg_match('/(?:^|\s)(?:return|throw|case|typeof|instanceof|void|delete|new|in|of)\s*$/', $trimmed);
            if ($isRegex) {
                $start = $i;
                $i++;
                while ($i < $len) {
                    if ($js[$i] === '\\') {
                        $i += 2;
                        continue;
                    }
                    if ($js[$i] === '[') {
                        $i++;
                        while ($i < $len) {
                            if ($js[$i] === '\\') {
                                $i += 2;
                                continue;
                            }
                            if ($js[$i] === ']') {
                                $i++;
                                break;
                            }
                            $i++;
                        }
                        continue;
                    }
                    if ($js[$i] === '/') {
                        $i++;
                        while ($i < $len && ctype_alpha($js[$i])) {
                            $i++;
                        }
                        break;
                    }
                    $i++;
                }
                $key = '___JSLIT' . ($n++) . '___';
                $protected[$key] = substr($js, $start, $i - $start);
                $out .= $key;
                continue;
            }
        }

        $out .= $c;
        $i++;
    }

    return $out;
}

function minifyHtmlBlock(string $html): string
{
    $protected = [];
    $i = 0;
    $html = preg_replace_callback(
        '#<(pre|textarea|script|style)(\s[^>]*)?>.*?</\1>#si',
        static function (array $m) use (&$protected, &$i): string {
            $key = '___PROTECTED_' . ($i++) . '___';
            $protected[$key] = $m[0];
            return $key;
        },
        $html
    ) ?? $html;

    $html = preg_replace('/\s+/', ' ', $html) ?? $html;
    $html = preg_replace('/>\s+</', '><', $html) ?? $html;

    return strtr($html, $protected);
}

function minifyStyleScriptBlocks(string $chunk): string
{
    $chunk = preg_replace_callback(
        '#<style(\s[^>]*)?>(.*?)</style>#si',
        static function (array $m): string {
            return '<style' . $m[1] . '>' . minifyCss($m[2]) . '</style>';
        },
        $chunk
    ) ?? $chunk;

    return preg_replace_callback(
        '#<script(?![^>]*\bsrc=)([^>]*)>(.*?)</script>#si',
        static function (array $m): string {
            return '<script' . $m[1] . '>' . minifyJs($m[2]) . '</script>';
        },
        $chunk
    ) ?? $chunk;
}

/**
 * Conservative minify for a fragment of a <script>/<style> body that is split by an
 * inline PHP tag. Line breaks are kept so `//` comments and ASI stay safe, and the
 * whitespace touching the PHP tag on either side is kept (as one character).
 */
function minifyRawTextFragment(string $text, bool $isScript): string
{
    if (trim($text) === '') {
        return $text === '' ? '' : (str_contains($text, "\n") ? "\n" : ' ');
    }
    preg_match('/^\s*/', $text, $lead);
    preg_match('/\s*$/', $text, $trail);
    $body = substr($text, strlen($lead[0]), strlen($text) - strlen($lead[0]) - strlen($trail[0]));
    if ($isScript) {
        // Drop whole-line // comments that end inside this fragment (never the last line,
        // which a following PHP tag may continue).
        $body = preg_replace('#^[ \t]*//[^\n]*\n#m', '', $body . "\n") ?? $body;
        $body = substr($body, 0, -1);
    }
    $collapse = static fn(string $ws): string => $ws === '' ? '' : (str_contains($ws, "\n") ? "\n" : ' ');
    if (!$isScript) {
        return $collapse($lead[0]) . minifyCss($body) . $collapse($trail[0]);
    }
    $lines = array_filter(array_map('trim', explode("\n", $body)), static fn(string $l): bool => $l !== '');

    return $collapse($lead[0]) . implode("\n", $lines) . $collapse($trail[0]);
}

/**
 * Minify one HTML chunk (text between PHP tags). $rawState carries an open
 * <script>/<style>/<pre>/<textarea> across chunks, so a block interrupted by an
 * inline PHP tag is never treated as plain HTML (whitespace-collapsed onto one line).
 */
function minifyHtmlChunk(string $chunk, string &$rawState): string
{
    $out = '';
    $pos = 0;
    $len = strlen($chunk);

    while ($pos < $len) {
        if ($rawState === '') {
            if (!preg_match('#<(script|style|pre|textarea)\b[^>]*>#i', $chunk, $m, PREG_OFFSET_CAPTURE, $pos)) {
                $out .= minifyHtmlBlock(substr($chunk, $pos));
                break;
            }
            $tagEnd = $m[0][1] + strlen($m[0][0]);
            $tag = strtolower($m[1][0]);
            $close = stripos($chunk, '</' . $tag . '>', $tagEnd);
            if ($close !== false) {
                // Complete block inside this chunk: original full minification.
                $blockEnd = $close + strlen('</' . $tag . '>');
                $html = minifyHtmlBlock(substr($chunk, $pos, $m[0][1] - $pos));
                $out .= $html . minifyStyleScriptBlocks(substr($chunk, $m[0][1], $blockEnd - $m[0][1]));
                $pos = $blockEnd;
                continue;
            }
            $out .= minifyHtmlBlock(substr($chunk, $pos, $tagEnd - $pos));
            $rawState = $tag;
            $pos = $tagEnd;
            continue;
        }

        $close = stripos($chunk, '</' . $rawState . '>', $pos);
        $part = $close === false ? substr($chunk, $pos) : substr($chunk, $pos, $close - $pos);
        if ($rawState === 'script' || $rawState === 'style') {
            $out .= minifyRawTextFragment($part, $rawState === 'script');
        } else {
            $out .= $part;
        }
        if ($close === false) {
            break;
        }
        $pos = $close;
        $rawState = '';
    }

    return $out;
}

function minifyInlinePhpBlock(string $code, string $openTag): string
{
    $min = minifyPhpCode($code);
    // PHP only recognizes inline blocks when <?php is followed by whitespace.
    if ($openTag === '<?php' && $min !== '') {
        $min = ' ' . ltrim($min);
    }

    return $min;
}

function minifyPhpCode(string $code): string
{
    // token_get_all() only parses PHP when the snippet starts with an open tag.
    $tokens = token_get_all("<?php\n" . $code);
    $out = '';
    $n = count($tokens);

    for ($i = 0; $i < $n; $i++) {
        if ($i === 0 && is_array($tokens[$i]) && $tokens[$i][0] === T_OPEN_TAG) {
            continue;
        }
        if ($i === 1 && is_array($tokens[$i]) && $tokens[$i][0] === T_WHITESPACE && trim($tokens[$i][1]) === '') {
            continue;
        }
        $token = $tokens[$i];

        if (is_array($token) && $token[0] === T_VARIABLE && $token[1] === '$css') {
            $j = $i + 1;
            while ($j < $n && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
                $j++;
            }
            if ($j < $n && is_string($tokens[$j]) && $tokens[$j] === '=') {
                $j++;
                while ($j < $n && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
                    $j++;
                }
                if ($j < $n && is_array($tokens[$j]) && $tokens[$j][0] === T_CONSTANT_ENCAPSED_STRING && $tokens[$j][1][0] === "'") {
                    $raw = substr($tokens[$j][1], 1, -1);
                    $raw = preg_replace("/\\\\(['\\\\])/", '$1', $raw) ?? $raw;
                    $min = minifyCss($raw);
                    $min = str_replace(['\\', "'"], ['\\\\', "\\'"], $min);
                    $out .= '$css=\'' . $min . '\'';
                    $i = $j;
                    continue;
                }
            }
        }

        if (is_string($token)) {
            $out .= $token;
            continue;
        }

        if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
            continue;
        }

        if ($token[0] === T_WHITESPACE) {
            if ($out !== '' && !preg_match('/[\s({\[;,=:$]$/', $out)) {
                $out .= ' ';
            }
            continue;
        }

        $out .= $token[1];
    }

    return $out;
}

function buildMinifiedPhp(string $source): string
{
    $banner = "<?php /* Generated by scripts/build-min.php — edit index.php and rebuild. */ ";
    $pos = 0;
    $len = strlen($source);
    $out = '';

    if (strncmp($source, '<?php', 5) !== 0) {
        fwrite(STDERR, "Expected index.php to start with <?php\n");
        exit(1);
    }

    // Drop the source file banner comment block; build script adds its own.
    $pos = 5;
    if (preg_match('/^\s*\/\*\*.*?\*\//s', substr($source, 5), $m)) {
        $pos = 5 + strlen($m[0]);
    }

    $inPhp = true;
    $isMainPhpBlock = true;
    $rawState = '';
    $lastOpenTag = '<?php';

    while ($pos < $len) {
        if ($inPhp) {
            $close = strpos($source, '?>', $pos);
            if ($close === false) {
                $code = substr($source, $pos);
                $out .= $isMainPhpBlock ? minifyPhpCode($code) : minifyInlinePhpBlock($code, $lastOpenTag);
                break;
            }
            $code = substr($source, $pos, $close - $pos);
            $out .= $isMainPhpBlock
                ? minifyPhpCode($code)
                : minifyInlinePhpBlock($code, $lastOpenTag);
            $isMainPhpBlock = false;
            $out .= '?>';
            $pos = $close + 2;
            $inPhp = false;
            continue;
        }

        if (preg_match('/<\?(?:php|=)/', $source, $m, PREG_OFFSET_CAPTURE, $pos)) {
            $open = $m[0][1];
            $out .= minifyHtmlChunk(substr($source, $pos, $open - $pos), $rawState);
            $out .= $m[0][0];
            $lastOpenTag = $m[0][0];
            $pos = $open + strlen($m[0][0]);
            $inPhp = true;
            continue;
        }

        $out .= minifyHtmlChunk(substr($source, $pos), $rawState);
        break;
    }

    return $banner . ltrim($out);
}

$source = file_get_contents($sourcePath);
if ($source === false) {
    fwrite(STDERR, "Failed to read {$sourcePath}\n");
    exit(1);
}

$built = buildMinifiedPhp($source);

if ($checkOnly) {
    if (!is_readable($outputPath)) {
        fwrite(STDERR, "index.min.php is missing; run: php scripts/build-min.php\n");
        exit(1);
    }
    $existing = file_get_contents($outputPath);
    if ($existing !== $built) {
        fwrite(STDERR, "index.min.php is out of date; run: php scripts/build-min.php\n");
        exit(1);
    }
    fwrite(STDOUT, "index.min.php is up to date.\n");
    exit(0);
}

if (file_put_contents($outputPath, $built) === false) {
    fwrite(STDERR, "Failed to write {$outputPath}\n");
    exit(1);
}

$sourceBytes = strlen($source);
$outputBytes = strlen($built);
$sourceGz = strlen(gzencode($source, 9));
$outputGz = strlen(gzencode($built, 9));

fwrite(STDOUT, "Wrote {$outputPath}\n");
fwrite(STDOUT, sprintf(
    "Size: %s → %s bytes (%.1f%%), gzip: %s → %s bytes (%.1f%%)\n",
    number_format($sourceBytes),
    number_format($outputBytes),
    100 - ($outputBytes / max(1, $sourceBytes) * 100),
    number_format($sourceGz),
    number_format($outputGz),
    100 - ($outputGz / max(1, $sourceGz) * 100)
));

$lint = shell_exec('php -l ' . escapeshellarg($outputPath) . ' 2>&1');
if ($lint === null || strpos($lint, 'No syntax errors') === false) {
    fwrite(STDERR, "Syntax check failed:\n{$lint}\n");
    exit(1);
}

foreach (['<?phpif', '<?phpelse', '<?phpendif', '<?phpforeach', '<?phpendforeach'] as $brokenTag) {
    if (strpos($built, $brokenTag) !== false) {
        fwrite(STDERR, "Build produced invalid inline PHP ({$brokenTag}); fix scripts/build-min.php.\n");
        exit(1);
    }
}

fwrite(STDOUT, trim($lint) . "\n");
