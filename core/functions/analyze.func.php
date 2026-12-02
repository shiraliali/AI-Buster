<?php

require_once __DIR__ . '/tokenize.func.php';
require_once __DIR__ . '/style.func.php';

const AI_BUSTER_MAX_BYTES = 131072;
const AI_BUSTER_MIN_TOKENS = 24;
const AI_BUSTER_ELEVATED_SCORE = 60;

function InconclusiveCode(string $reason, string $message, ?string $language = null): array
{
    return [
        'analyze_result' => $message,
        'analyze_score' => 'NA/100',
        'status' => 'inconclusive',
        'language' => $language,
        'reason' => $reason,
        'evidence' => [],
    ];
}

function BrowserJavaScriptMarkers(array $tokens): array
{
    $browser = false;
    $node = false;
    $globals = ['document', 'window', 'navigator', 'localStorage', 'sessionStorage', 'history',
        'location', 'customElements', 'HTMLElement'];
    $browserCalls = ['alert', 'addEventListener', 'removeEventListener', 'requestAnimationFrame',
        'fetch', 'XMLHttpRequest', 'MutationObserver', 'IntersectionObserver', '$', 'jQuery'];

    foreach ($tokens as $index => [$value, $line, $literal]) {
        $previous = $tokens[$index - 1][0] ?? null;
        $previousLine = $tokens[$index - 1][1] ?? $line;
        $next = $tokens[$index + 1][0] ?? null;
        $second = $tokens[$index + 2][0] ?? null;
        if ($literal !== null && substr($literal, 1, 5) === 'node:'
            && (in_array($previous, ['import', 'from'], true)
                || ($previous === '(' && in_array($tokens[$index - 2][0] ?? null, ['import', 'require'], true)))) {
            $node = true;
        }

        if (in_array($previous, ['.', '?.'], true)) {
            continue;
        }
        $requirePath = $tokens[$index + 2][2] ?? null;
        if (($value === 'require' && $next === '(' && $requirePath !== null && !preg_match('/\.php[\'"]$/i', $requirePath))
            || ($value === 'module' && $next === '.' && $second === 'exports')
            || ($value === 'exports' && in_array($next, ['.', '['], true))
            || ($value === 'process' && $next === '.' && in_array($second, ['env', 'argv', 'exit', 'cwd', 'nextTick'], true))
            || in_array($value, ['__dirname', '__filename'], true)) {
            $node = true;
        }

        $statementStart = $previous === null || $previousLine < $line
            || in_array($previous, [';', '{', '}', '(', ')', 'export', 'default'], true);
        $expressionStart = $statementStart
            || in_array($previous, ['=', '=>', '[', ':', ',', 'return', 'await', 'async', '!', '?', '&&', '||', '??', 'new'], true);

        if ($value === '=>' && $previous !== null && $next !== null) {
            $browser = true;
        } elseif ($statementStart && in_array($value, ['const', 'let', 'var'], true)) {
            $browser = $browser || in_array($next, ['{', '['], true)
                || ($next !== null && preg_match('/^[\p{L}\p{Nl}_$]/u', $next)
                    && (in_array($second, ['=', ';', ',', 'of', 'in', ')'], true)
                        || ($tokens[$index + 2][1] ?? PHP_INT_MAX) > $line));
        } elseif ($expressionStart && $value === 'function') {
            $browser = $browser || $next === '(' || $second === '('
                || ($next === '*' && ($tokens[$index + 3][0] ?? null) === '(');
        } elseif ($expressionStart && $value === 'class') {
            $browser = $browser || in_array($next, ['{', 'extends'], true) || in_array($second, ['{', 'extends'], true);
        } elseif ($expressionStart && (($value === 'import' && in_array($next, ['{', '(', '*', '<literal>'], true))
            || ($value === 'import' && $second === 'from')
            || ($value === 'export' && in_array($next, ['default', '{', '*'], true)))) {
            $browser = true;
        } elseif ($expressionStart && ((in_array($value, $globals, true) && in_array($next, ['.', '?.', '['], true))
            || (in_array($value, $browserCalls, true) && $next === '('))) {
            $browser = true;
        }
    }

    return [$browser, $node];
}

function HasPhpVariableAssignment(array $tokens): bool
{
    foreach ($tokens as $index => [$value]) {
        if (str_starts_with($value, '$') && ($tokens[$index + 1][0] ?? null) === '=') {
            return true;
        }
    }

    return false;
}

function CodeTokenClues(array $tokens, int $lineOffset): array
{
    $placeholderLines = [];
    $repeatedCallLines = [];
    $previousCall = null;
    $previousLine = 0;
    $lineTokens = [];
    $line = $tokens[0][1] ?? 0;

    foreach ($tokens as [$value, $tokenLine, $literal]) {
        if ($literal !== null && preg_match('/^[\'"](?:YOUR_(?:API_KEY|ACCESS_TOKEN|CLIENT_ID|ENDPOINT|URL)|REPLACE_ME)[\'"]$/D', $literal)) {
            $placeholderLines[] = $tokenLine + $lineOffset;
        }

        if ($tokenLine !== $line) {
            $call = SingleLineCall($lineTokens);
            if ($call !== null && $call === $previousCall && $line === $previousLine + 1) {
                $repeatedCallLines[] = $previousLine + $lineOffset;
                $repeatedCallLines[] = $line + $lineOffset;
            }
            $previousCall = $call;
            $previousLine = $line;
            $line = $tokenLine;
            $lineTokens = [];
        }
        $lineTokens[] = [$value, $literal];
    }

    if ($previousCall !== null && $line === $previousLine + 1 && SingleLineCall($lineTokens) === $previousCall) {
        $repeatedCallLines[] = $previousLine + $lineOffset;
        $repeatedCallLines[] = $line + $lineOffset;
    }

    return ['placeholder_literals' => $placeholderLines, 'repeated_calls' => $repeatedCallLines];
}

function SingleLineCall(array $tokens): ?array
{
    $values = array_column($tokens, 0);
    if (count($values) < 6 || array_slice($values, -2) !== [')', ';']
        || count(array_keys($values, ';', true)) !== 1) {
        return null;
    }

    $opening = array_search('(', $values, true);
    if ($opening === false || !preg_match('/^\$?[\p{L}_$][\p{L}\p{N}_$]*(?: (?:\.|->|::) [\p{L}_$][\p{L}\p{N}_$]*)+$/uD', implode(' ', array_slice($values, 0, $opening)))) {
        return null;
    }

    foreach ($tokens as [$value, $literal]) {
        if ($value === '<literal>' && $literal === null) {
            return null;
        }
    }

    return $tokens;
}

function CodeEvidence(array $code, int $lineOffset): array
{
    $matches = [
        'ai_attribution' => [],
        'usage_instructions' => [],
        'explanatory_comments' => [],
        'placeholder_comments' => [],
        'restated_parameters' => [],
        'header_walkthrough' => [],
    ];
    $responseCodes = null;

    foreach ($code['comments'] as [$comment, $startLine]) {
        array_push($matches['restated_parameters'], ...RestatedParameterLines($comment, $startLine + $lineOffset));
        if ($startLine < $code['tokens'][0][1] && str_starts_with($comment, '/*')) {
            $responseCodes ??= HttpResponseCodes($code['tokens']);
            array_push($matches['header_walkthrough'], ...HeaderWalkthroughLines($comment, $startLine + $lineOffset, $responseCodes));
        }
        foreach (explode("\n", $comment) as $index => $line) {
            $lineNumber = $startLine + $index + $lineOffset;
            $line = trim($line, " \t/*#");
            if (preg_match('/^(?:(?:this )?(?:code|snippet|function|script) (?:was |is )?)?(?:generated|written|created|produced) (?:in part )?(?:by|with|using) (?:an? )?(?:AI(?: assistant| model)?|ChatGPT|GitHub Copilot|Claude|Gemini|OpenAI)\b/i', $line)) {
                $matches['ai_attribution'][] = $lineNumber;
            } elseif (preg_match("/^(?:here(?:'s| is) (?:an? |the |how )|you can (?:replace|modify|adjust|change|customize)\b|(?:replace|adjust|change|customize) .+ (?:as needed|for your (?:own )?(?:use|project|application))\b)/i", $line)) {
                $matches['usage_instructions'][] = $lineNumber;
            } elseif (preg_match('/^(?:(?:this|the) (?:function|code|script|method) (?:will|is designed to)\b|step\s+[0-9]+\s*[:.)-])/i', $line)) {
                $matches['explanatory_comments'][] = $lineNumber;
            } elseif (preg_match('/^(?:your (?:code|logic|implementation) (?:goes )?here|(?:add|insert|implement) your (?:own )?(?:code|logic|implementation) here|placeholder for)\b/i', $line)) {
                $matches['placeholder_comments'][] = $lineNumber;
            }
        }
    }

    $matches['parallel_fallbacks'] = ParallelFallbackLines($code['tokens'], $lineOffset);
    $matches += CodeTokenClues($code['tokens'], $lineOffset);
    $rules = [
        'ai_attribution' => [1, 65, 'A comment attributes the code to an AI tool.'],
        'usage_instructions' => [1, 18, 'Comments give instructions for adapting the snippet.'],
        'explanatory_comments' => [2, 20, 'Multiple comments explain the code as a walkthrough.'],
        'placeholder_comments' => [1, 12, 'A comment leaves part of the implementation as a placeholder.'],
        'placeholder_literals' => [1, 8, 'The code contains a template placeholder value.'],
        'repeated_calls' => [2, 8, 'Two adjacent lines repeat the same call.'],
        'restated_parameters' => [1, 24, 'Documentation paraphrases a parameter name and uses a generic return description.'],
        'header_walkthrough' => [1, 32, 'The file header walks through several HTTP outcomes also present in the code.'],
        'parallel_fallbacks' => [2, 32, 'Adjacent assignments apply the same validation or fallback pattern to one input.'],
    ];

    $evidence = [];
    foreach ($rules as $id => [$minimum, $points, $summary]) {
        $lines = array_values(array_unique($matches[$id]));
        if (count($lines) < $minimum) {
            continue;
        }
        if ($id === 'usage_instructions' && count($lines) > 1) {
            $points = 32;
        }

        $evidence[] = [
            'id' => $id,
            'summary' => $summary,
            'points' => $points,
            'lines' => array_slice($lines, 0, 3),
        ];
    }

    usort($evidence, static fn (array $first, array $second): int => $second['points'] <=> $first['points']);
    return $evidence;
}

function AnalyzeCode(mixed $source): array
{
    if (!is_string($source) || $source === '') {
        return InconclusiveCode('invalid_input', 'Submit PHP or browser JavaScript code to analyze.');
    }
    if (strlen($source) > AI_BUSTER_MAX_BYTES) {
        return InconclusiveCode('too_large', 'Submit up to 128 KiB of code.');
    }
    if (!preg_match('//u', $source) || str_contains($source, "\0")) {
        return InconclusiveCode('invalid_input', 'Submit UTF-8 encoded code.');
    }

    $source = str_replace(["\r\n", "\r"], "\n", $source);
    if (str_starts_with($source, "\xEF\xBB\xBF")) {
        $source = substr($source, 3);
    }

    $lineOffset = 0;
    $hint = null;
    if (preg_match('/\A(\s*)```([\w+-]*)[^\S\n]*\n(.*?)\n[ \t]*```\s*\z/s', $source, $fence)) {
        $hint = match (strtolower($fence[2])) {
            '' => null,
            'php' => 'php',
            'js', 'javascript' => 'javascript',
            default => 'unsupported',
        };
        if ($hint === 'unsupported') {
            return InconclusiveCode('unsupported_language', 'Supported languages are PHP and browser JavaScript.');
        }

        $lineOffset = substr_count($fence[1], "\n") + 1;
        $source = $fence[3];
    }

    if (trim($source) === '') {
        return InconclusiveCode('invalid_input', 'Submit PHP or browser JavaScript code to analyze.');
    }

    $tagged = (bool) preg_match('/\A\s*<\?(?:php\b|=)/i', $source);
    $php = null;
    if ($hint !== 'javascript') {
        try {
            $php = TokenizePhp($source, $tagged);
        } catch (ParseError) {
            if ($tagged || $hint === 'php') {
                return InconclusiveCode('unrecognized_code', 'The PHP snippet could not be parsed.', 'php');
            }
        }
    }

    if ($php !== null && ($tagged || $hint === 'php')) {
        $language = 'php';
        $code = $php;
    } else {
        $offset = 0;
        $line = 1;
        $javascript = TokenizeJavaScript($source, $offset, $line);
        [$browser, $node] = $javascript === null ? [false, false] : BrowserJavaScriptMarkers($javascript['tokens']);

        $phpOnly = $php['php_only'] ?? false;
        if ($node && ($browser || !$phpOnly)) {
            return InconclusiveCode('unsupported_environment', 'Submit JavaScript intended to run in the browser.', 'javascript');
        }
        if ($phpOnly) {
            $language = 'php';
            $code = $php;
        } elseif ($browser) {
            $language = 'javascript';
            $code = $javascript;
        } elseif ($hint === null && $php !== null && HasPhpVariableAssignment($php['tokens'])) {
            $language = 'php';
            $code = $php;
        } else {
            return InconclusiveCode('unrecognized_code', 'No supported code was recognized. Submit a complete PHP or browser JavaScript snippet.', $hint);
        }
    }

    if (count($code['tokens']) < AI_BUSTER_MIN_TOKENS) {
        return InconclusiveCode('insufficient_code', 'The snippet is too short to assess.', $language);
    }

    $evidence = CodeEvidence($code, $lineOffset);
    $score = min(100, array_sum(array_column($evidence, 'points')));
    $message = match (true) {
        $score === 0 => 'No AI-generation clues matched. Authorship is undetermined.',
        $score >= AI_BUSTER_ELEVATED_SCORE => 'The snippet has several clues consistent with generated code. Authorship is undetermined.',
        default => 'The snippet contains weak AI-generation clues. Authorship is undetermined.',
    };

    return [
        'analyze_result' => $message,
        'analyze_score' => $score . '/100',
        'status' => 'analyzed',
        'language' => $language,
        'reason' => null,
        'evidence' => $evidence,
    ];
}
