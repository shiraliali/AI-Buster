<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/core/functions/analyze.func.php';

function ReadBenchmarkCases(string $path): array
{
    $cases = [];
    foreach (new SplFileObject($path, 'r') as $index => $line) {
        if (trim($line) === '') {
            continue;
        }

        $case = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        $language = $case['language'] ?? null;
        $id = $case['id'] ?? null;
        if (!is_string($id) || $id === '' || isset($cases[$id]) || !is_string($case['code'] ?? null)
            || !in_array($case['label'] ?? null, ['human', 'generated', 'mixed', 'control'], true)
            || (!in_array($language, ['php', 'javascript'], true) && !($case['label'] === 'control' && $language === null))) {
            throw new InvalidArgumentException('Invalid benchmark case on line ' . ($index + 1));
        }
        $case['language'] = $language;
        $cases[$id] = $case;
    }

    return array_values($cases);
}

function LegacyResult(string $checkout, string $code, bool $repairRegexSyntax): array
{
    $runner = <<<'RUNNER'
$checkout = $argv[1];
$_SERVER['DOCUMENT_ROOT'] = $checkout;
require $checkout . '/definition/define.php';
if ($argv[2] === 'repair') {
    // Override malformed PCRE patterns before loading the legacy constants.
    define('PERLANG', '/[\#]\s*([^\n]*[\x{0600}-\x{06FF}]+)\s*|[\/]{2}\s*([^\n]*[\x{0600}-\x{06FF}]+)\s*/u');
    define('MESS', '/(\/\/.*|\/\*.*?\*\/)/');
    define('MESSEN', '/[\/\/|#|\/\*].*\s*$/m');
}
require $checkout . '/definition/detectors.php';
require $checkout . '/core/functions/analyze.func.php';
MessureFoolness(stream_get_contents(STDIN));
RUNNER;
    // Keep diagnostics from the historical regexes out of its JSON result.
    $process = proc_open(
        [PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=0', '-r', $runner, $checkout, $repairRegexSyntax ? 'repair' : 'raw'],
        [['pipe', 'r'], ['pipe', 'w'], STDERR],
        $pipes
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Could not launch the historical analyzer.');
    }

    fwrite($pipes[0], $code);
    fclose($pipes[0]);
    $json = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $exitCode = proc_close($process);
    $result = json_decode($json, true);
    if ($exitCode !== 0 || !isset($result['analyze_score'])) {
        return ['analyze_score' => 'error', 'status' => 'error'];
    }

    return [
        'analyze_score' => $result['analyze_score'],
        'status' => $result['analyze_score'] === 'NA/100' || strlen($code) < 30 ? 'inconclusive' : 'analyzed',
    ];
}

function ShowBenchmark(array $cases, array $results, string $name): void
{
    foreach (['php', 'javascript'] as $language) {
        $counts = $flagged = $abstentions = $errors = ['human' => 0, 'generated' => 0, 'mixed' => 0];

        foreach ($cases as $case) {
            $label = $case['label'];
            if ($case['language'] !== $language || !isset($counts[$label])) {
                continue;
            }

            $result = $results[$case['id']];
            $counts[$label]++;
            if ($result['status'] === 'error') {
                $errors[$label]++;
            } elseif ($result['status'] === 'inconclusive') {
                $abstentions[$label]++;
            } elseif ((float) $result['analyze_score'] >= AI_BUSTER_ELEVATED_SCORE) {
                $flagged[$label]++;
            }
        }

        printf(
            "%s %s\tfalse flags %d/%d\tgenerated caught %d/%d\tabstentions %d/%d\terrors %d\n",
            $name,
            $language,
            $flagged['human'],
            $counts['human'],
            $flagged['generated'],
            $counts['generated'],
            array_sum($abstentions),
            array_sum($counts),
            array_sum($errors)
        );
        if ($counts['mixed'] > 0) {
            printf(
                "%s %s mixed\tflagged %d/%d\tabstentions %d/%d\terrors %d\n",
                $name,
                $language,
                $flagged['mixed'],
                $counts['mixed'],
                $abstentions['mixed'],
                $counts['mixed'],
                $errors['mixed']
            );
        }
    }
}

$options = getopt('', ['legacy:', 'corpus:']);
$legacy = isset($options['legacy']) ? realpath($options['legacy']) : null;
if ($legacy !== null && ($legacy === false || !is_file($legacy . '/definition/detectors.php')
    || !is_file($legacy . '/core/functions/analyze.func.php'))) {
    fwrite(STDERR, "Pass the path to an export of the historical analyzer.\n");
    exit(2);
}

$cases = isset($options['corpus'])
    ? ReadBenchmarkCases($options['corpus'])
    : require __DIR__ . '/benchmark-corpus.php';
$currentResults = [];
$legacyResults = [];
$repairedResults = [];
echo "sample\tlabel\texpected language\tcurrent language\tcurrent status\tcurrent score\tlegacy score\tlegacy repaired score\n";

foreach ($cases as $case) {
    $id = $case['id'];
    $current = $currentResults[$id] = AnalyzeCode($case['code']);
    $old = $legacy === null ? null : ($legacyResults[$id] = LegacyResult($legacy, $case['code'], false));
    $repaired = $legacy === null ? null : ($repairedResults[$id] = LegacyResult($legacy, $case['code'], true));
    echo implode("\t", [
        $id,
        $case['label'],
        $case['language'] ?? 'n/a',
        $current['language'] ?? 'n/a',
        $current['status'],
        $current['analyze_score'],
        $old['analyze_score'] ?? 'n/a',
        $repaired['analyze_score'] ?? 'n/a',
    ]) . "\n";
}

echo "\n";
if ($legacyResults !== []) {
    ShowBenchmark($cases, $legacyResults, 'Legacy');
    ShowBenchmark($cases, $repairedResults, 'Legacy (regex syntax repaired)');
}
ShowBenchmark($cases, $currentResults, 'Current');
