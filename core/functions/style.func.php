<?php

function RestatedParameterLines(string $comment, int $startLine): array
{
    if (!str_starts_with($comment, '/**')
        || !preg_match('/^\s*\*\s*@returns?\s+(?:\{[^}\n]+\}|\S+)[ \t]+(?:- +)?the +\S/im', $comment)) {
        return [];
    }

    $matched = [];
    foreach (explode("\n", $comment) as $index => $line) {
        if (!preg_match('/^\s*\*\s*@param\s+(?:\{[^}]+\}|\S+)\s+\$?(\w+)\s+(?:- +)?the ([a-z0-9 ]+)[.!]?\s*$/i', $line, $parts)) {
            continue;
        }

        $name = preg_replace('/(?<=[a-z0-9])(?=[A-Z])|_+/', ' ', $parts[1]);
        $description = preg_replace('/ to [a-z]+$/i', '', trim($parts[2]));
        if (strcasecmp($name, $description) === 0) {
            $matched[] = $startLine + $index;
        }
    }

    return $matched;
}

function HeaderWalkthroughLines(string $comment, int $startLine, array $responseCodes): array
{
    if (str_word_count($comment) < 65
        || preg_match_all('/\b(?:if|when|once|only|must|never|unless)\b/i', $comment) < 3) {
        return [];
    }

    $matchedCodes = [];
    $matchedLines = [];
    foreach (explode("\n", $comment) as $index => $line) {
        preg_match_all('/\b[245][0-9]{2}\b/', $line, $numbers);
        $codes = array_intersect($numbers[0], $responseCodes);
        if ($codes !== []) {
            $matchedCodes = array_merge($matchedCodes, $codes);
            $matchedLines[] = $startLine + $index;
        }
    }

    return count(array_unique($matchedCodes)) >= 2 ? $matchedLines : [];
}

function HttpResponseCodes(array $tokens): array
{
    $codes = [];
    foreach ($tokens as $index => [$value]) {
        if (($tokens[$index + 1][0] ?? null) !== '('
            || !preg_match('/^(?:http_response_code|set_?status_?code|(?:respond|reply|send_?response)\w*)$/iD', $value)) {
            continue;
        }

        for ($position = $index + 2; $position < $index + 12; $position++) {
            $argument = $tokens[$position][0] ?? null;
            if (in_array($argument, [null, ',', ')', ';'], true)) {
                break;
            }
            if (preg_match('/^[245][0-9]{2}$/D', $argument)) {
                $codes[] = $argument;
            }
        }
    }

    return array_values(array_unique($codes));
}

function ParallelFallbackLines(array $tokens, int $lineOffset): array
{
    $fallbacks = [];
    $lineTokens = [];
    $line = $tokens[0][1] ?? 0;
    $previousFallback = null;

    foreach ($tokens as [$value, $tokenLine, $literal]) {
        if ($tokenLine !== $line) {
            $previousFallback = MatchFallbackLine($lineTokens, $line, $previousFallback, $fallbacks);
            $lineTokens = [];
            $line = $tokenLine;
        }
        $lineTokens[] = [$value, $literal];
    }

    MatchFallbackLine($lineTokens, $line, $previousFallback, $fallbacks);
    return array_map(static fn (int $number): int => $number + $lineOffset, $fallbacks);
}

function MatchFallbackLine(array $tokens, int $line, ?array $previous, array &$lines): ?array
{
    if (count($tokens) > 40) {
        return null;
    }

    $statement = implode(' ', array_column($tokens, 0));
    $conversion = <<<'REGEX'
~^(?:
    (?:const|let|var)\ \w+\ =\ (?:Number|String|Boolean)\ \(\ (?<js>[$\w]+)\ \.\ \w+
  | \$\w+\ =\ \(\s*(?:int|integer|float|double|string|bool|boolean)\s*\)\ \(\ (?<php>\$\w+)\ \[\ <literal>\ \]
)\ (?:\?\?|\|\|)\ (?:<literal>|\d+(?:\.\d+)?|true|false|null)\ \)\ ;$~xD
REGEX;
    $guard = <<<'REGEX'
~^\$\w+ = is_array \( (\$\w+) \) && is_string \( \1 \[ <literal> \] \?\? null \) \? \1 \[ <literal> \] : <literal> ;$~D
REGEX;

    if (preg_match($conversion, $statement, $match, PREG_UNMATCHED_AS_NULL)) {
        $patternType = 'conversion';
        $receiver = $match['js'] ?? $match['php'];
    } elseif (preg_match($guard, $statement, $match)) {
        $patternType = 'guard';
        $receiver = $match[1];
        $literals = array_values(array_filter(array_column($tokens, 1), static fn (?string $value): bool => $value !== null));
        if (count($literals) !== 3 || $literals[0] !== $literals[1]) {
            return null;
        }
    } else {
        return null;
    }

    if ($previous !== null && $previous[0] + 1 === $line && $previous[1] === $patternType
        && $previous[2] === $receiver && $previous[3] !== $tokens
        && ($patternType !== 'guard' || $previous[4] !== $literals[0])) {
        $lines[] = $previous[0];
        $lines[] = $line;
    }

    return [$line, $patternType, $receiver, $tokens, $literals[0] ?? null];
}
