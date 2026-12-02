<?php

function TokenizePhp(string $source, bool $tagged): array
{
    $input = $tagged ? $source : '<?php ' . $source;
    $rawTokens = @token_get_all($input, TOKEN_PARSE);
    $tokens = [];
    $comments = [];
    $phpOnly = false;
    $line = 1;
    $literalEnd = null;
    $interpolationDepth = 0;
    $phpOnlyTokens = [
        T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_DOUBLE_ARROW,
        T_ECHO, T_NAMESPACE, T_REQUIRE, T_REQUIRE_ONCE, T_INCLUDE, T_INCLUDE_ONCE,
        T_FOREACH, T_START_HEREDOC,
    ];

    foreach ($rawTokens as $rawToken) {
        [$type, $value] = is_array($rawToken) ? $rawToken : [null, $rawToken];
        $startLine = $line;
        $line += substr_count($value, "\n");

        if ($literalEnd !== null) {
            if ($type === T_CURLY_OPEN || $type === T_DOLLAR_OPEN_CURLY_BRACES
                || ($interpolationDepth > 0 && $value === '{')) {
                $interpolationDepth++;
            } elseif ($interpolationDepth > 0 && $value === '}') {
                $interpolationDepth--;
            } elseif ($interpolationDepth === 0 && ($type ?? $value) === $literalEnd) {
                $literalEnd = null;
            }
            continue;
        }

        if (in_array($type, [T_OPEN_TAG, T_OPEN_TAG_WITH_ECHO, T_CLOSE_TAG, T_INLINE_HTML, T_WHITESPACE], true)) {
            continue;
        }
        if ($type === T_COMMENT || $type === T_DOC_COMMENT) {
            $comments[] = [$value, $startLine];
            continue;
        }

        $phpOnly = $phpOnly || in_array($type, $phpOnlyTokens, true);
        $literal = $type === T_CONSTANT_ENCAPSED_STRING ? $value : null;
        if ($type === T_START_HEREDOC || ($type === null && ($value === '"' || $value === '`'))) {
            $literalEnd = $type === T_START_HEREDOC ? T_END_HEREDOC : $value;
            $value = '<literal>';
        } elseif ($type === T_CONSTANT_ENCAPSED_STRING) {
            $value = '<literal>';
        }
        $tokens[] = [$value, $startLine, $literal];
    }

    return ['tokens' => $tokens, 'comments' => $comments, 'php_only' => $phpOnly];
}

function JavaScriptCanStartRegex(array $tokens, bool $afterControlHeader, bool $afterStatementBlock): bool
{
    if ($tokens === [] || $afterControlHeader || $afterStatementBlock) {
        return true;
    }

    $previous = $tokens[array_key_last($tokens)][0];
    $beforePrevious = $tokens[count($tokens) - 2][0] ?? null;
    if (in_array($beforePrevious, ['.', '?.'], true)) {
        return false;
    }

    return in_array($previous, [
        '(', '[', '{', ',', ';', ':', '=', '=>', '?', '??', '||', '&&', '!', '~',
        '==', '===', '!=', '!==', '<', '>', '<=', '>=', '+', '-', '*', '%', '/', '**',
        '&', '|', '^', '<<', '>>', '>>>', '+=', '-=', '*=', '/=', '%=', '&=', '|=', '^=',
        '**=', '<<=', '>>=', '>>>=', '&&=', '||=', '??=',
        'return', 'throw', 'yield', 'case', 'delete', 'void', 'typeof', 'in', 'of',
        'instanceof', 'else', 'do',
    ], true);
}

function SkipJavaScriptTemplate(string $source, int &$offset, int &$line, int $depth): bool
{
    $length = strlen($source);
    $offset++;
    while ($offset < $length) {
        $character = $source[$offset++];
        if ($character === '`') {
            return true;
        }
        if ($character === "\\") {
            if ($offset < $length) {
                if ($source[$offset] === "\n") {
                    $line++;
                } elseif ($source[$offset] === "\xE2"
                    && in_array(substr($source, $offset, 3), ["\u{2028}", "\u{2029}"], true)) {
                    $offset += 2;
                    $line++;
                }
                $offset++;
            }
        } elseif ($character === '$' && ($source[$offset] ?? null) === '{') {
            $offset++;
            if (TokenizeJavaScript($source, $offset, $line, $depth + 1) === null) {
                return false;
            }
        } elseif ($character === "\n") {
            $line++;
        } elseif ($character === "\xE2" && in_array(substr($source, $offset - 1, 3), ["\u{2028}", "\u{2029}"], true)) {
            $offset += 2;
            $line++;
        }
    }

    return false;
}

/**
 * Scan browser JavaScript without executing it. Template substitutions are
 * scanned for balanced delimiters and skipped as part of the template literal.
 */
function TokenizeJavaScript(string $source, int &$offset, int &$line, int $templateDepth = 0): ?array
{
    if ($templateDepth > 24) {
        return null;
    }

    $tokens = [];
    $comments = [];
    $delimiters = [];
    $length = strlen($source);
    $afterControlHeader = false;
    $afterStatementBlock = false;
    $closing = [')' => '(', ']' => '[', '}' => '{'];
    $pattern = <<<'REGEX'
~\G(?:
    (?<space>[\s\x{2028}\x{2029}\x{FEFF}]+)
  | (?<comment>//[^\n\x{2028}\x{2029}]*|/\*[\s\S]*?\*/)
  | (?<string>"(?:\\[\s\S]|[^"\\\n]++)*+"|'(?:\\[\s\S]|[^'\\\n]++)*+')
  | (?<identifier>[\p{L}\p{Nl}_$][\p{L}\p{Nl}\p{N}\p{M}\p{Pc}$\x{200C}\x{200D}]*)
  | (?<number>0[xX][\da-fA-F_]+n?|0[bB][01_]+n?|0[oO][0-7_]+n?|(?:\d[\d_]*(?:\.[\d_]*)?|\.\d[\d_]*)(?:[eE][+-]?\d[\d_]*)?n?)
  | (?<operator>\?\.(?!\d)|>>>=|===|!==|>>>|<<=|>>=|\*\*=|\|\|=|&&=|\?\?=|\.\.\.|\+\+|--|=>|==|!=|<=|>=|\*\*|<<|>>|&&|\|\||\?\?|[+*/%&|^-]=|[{}()\[\];,.?:+*/%=!<>&|^\x7e#-])
)~ux
REGEX;
    $regexLiteral = <<<'REGEX'
~\G/(?:\\[^\n\x{2028}\x{2029}]|\[(?:\\[^\n\x{2028}\x{2029}]|[^\]\\\n\x{2028}\x{2029}]++)*+\]|[^/\[\\\n\x{2028}\x{2029}]++)++/[dgimsuvy]*~u
REGEX;

    while ($offset < $length) {
        $startLine = $line;
        $character = $source[$offset];
        $literal = null;
        if ($character === '}' && $templateDepth > 0 && $delimiters === []) {
            $offset++;
            return ['tokens' => $tokens, 'comments' => $comments];
        }

        if ($character === '`') {
            if (!SkipJavaScriptTemplate($source, $offset, $line, $templateDepth)) {
                return null;
            }
            $value = '<literal>';
        } elseif ($character === '/' && !in_array($source[$offset + 1] ?? '', ['/', '*'], true)
            && JavaScriptCanStartRegex($tokens, $afterControlHeader, $afterStatementBlock)) {
            if (!preg_match($regexLiteral, $source, $match, 0, $offset)) {
                return null;
            }
            $offset += strlen($match[0]);
            $value = '<literal>';
        } else {
            if (!preg_match($pattern, $source, $match, PREG_UNMATCHED_AS_NULL, $offset)) {
                return null;
            }
            $offset += strlen($match[0]);
            $line += substr_count($match[0], "\n") + substr_count($match[0], "\u{2028}") + substr_count($match[0], "\u{2029}");
            if ($match['space'] !== null) {
                continue;
            }
            if ($match['comment'] !== null) {
                $comments[] = [str_replace(["\u{2028}", "\u{2029}"], "\n", $match[0]), $startLine];
                continue;
            }
            if ($character === '/' && ($source[$offset] ?? null) === '*' && $match['operator'] === '/') {
                return null;
            }
            $literal = $match['string'];
            $value = $match['string'] !== null || $match['number'] !== null ? '<literal>' : $match[0];
        }

        $previous = $tokens[count($tokens) - 1][0] ?? null;
        $followsControlHeader = $afterControlHeader;
        $afterControlHeader = $afterStatementBlock = false;
        if (isset($closing[$value])) {
            $delimiter = array_pop($delimiters);
            if ($delimiter === null || $delimiter[0] !== $closing[$value]) {
                return null;
            }
            $afterControlHeader = $value === ')' && $delimiter[1];
            $afterStatementBlock = $value === '}' && $delimiter[1];
        } elseif (in_array($value, ['(', '[', '{'], true)) {
            $beforePrevious = $tokens[count($tokens) - 2][0] ?? null;
            $isControl = $value === '(' && !in_array($beforePrevious, ['.', '?.'], true)
                && in_array($previous, ['if', 'while', 'for', 'with', 'switch', 'catch'], true);
            $isStatementBlock = $value === '{'
                && ($followsControlHeader || in_array($previous, [null, ';', 'else', 'try', 'finally', 'do'], true));
            $delimiters[] = [$value, $isControl || $isStatementBlock];
        }
        $tokens[] = [$value, $startLine, $literal];
    }

    if ($delimiters !== [] || $templateDepth > 0) {
        return null;
    }

    return ['tokens' => $tokens, 'comments' => $comments];
}
