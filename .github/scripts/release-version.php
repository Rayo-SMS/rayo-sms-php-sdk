<?php

declare(strict_types=1);

/*
 * Checks the version the Release workflow was asked to publish against the repository's tags, and writes the
 * step outputs `tag`, `prerelease` and `latest` to $GITHUB_OUTPUT.
 *
 * Usage: git tag --list 'v*' | php .github/scripts/release-version.php <version>
 *
 * - The version is X.Y.Z, or a pre-release of it that Composer reads: -alphaN, -betaN or -RCN.
 * - Its tag must not exist yet.
 * - It must be newer than the latest tag of its own major version, so 1.4.1 can still be released after 2.0.0.
 *   A major version without tags must be newer than every tag, so a typo such as 0.1.0 after 1.x is refused.
 * - It is marked the latest GitHub Release only when it is stable and newer than every stable tag.
 *
 * Tags that are not versions of this form (a scratch tag such as v9-test) are ignored.
 */

const VERSION_PATTERN = '/^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)(-(alpha|beta|RC)[0-9]+)?$/D';

function fail(string $message): never
{
    echo "::error::{$message}\n";
    exit(1);
}

function major(string $version): int
{
    return (int) explode('.', $version, 2)[0];
}

/** @param list<string> $versions */
function highest(array $versions): ?string
{
    $highest = null;
    foreach ($versions as $version) {
        if ($highest === null || version_compare($version, $highest, '>')) {
            $highest = $version;
        }
    }

    return $highest;
}

$version = $argv[1] ?? '';
if (preg_match(VERSION_PATTERN, $version) !== 1) {
    fail("\"{$version}\" is not a version such as 1.0.0, 1.1.0-beta1 or 1.1.0-RC2 (no leading v).");
}
$tag = "v{$version}";

$versions = [];
foreach (file('php://stdin', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
    $existing = trim($line);
    if ($existing === $tag) {
        fail("Tag {$tag} already exists.");
    }
    if (str_starts_with($existing, 'v') && preg_match(VERSION_PATTERN, substr($existing, 1)) === 1) {
        $versions[] = substr($existing, 1);
    }
}

$sameMajor = array_values(array_filter($versions, static fn (string $v): bool => major($v) === major($version)));
$previous = highest($sameMajor !== [] ? $sameMajor : $versions);
if ($previous !== null && !version_compare($version, $previous, '>')) {
    $scope = $sameMajor !== [] ? 'the latest ' . major($version) . '.x tag' : 'the latest tag';
    fail("{$tag} is not newer than v{$previous}, {$scope}.");
}

$prerelease = str_contains($version, '-');
$latestStable = highest(array_values(array_filter($versions, static fn (string $v): bool => !str_contains($v, '-'))));
$latest = !$prerelease && ($latestStable === null || version_compare($version, $latestStable, '>'));

$outputs = sprintf(
    "tag=%s\nprerelease=%s\nlatest=%s\n",
    $tag,
    $prerelease ? 'true' : 'false',
    $latest ? 'true' : 'false',
);
$file = getenv('GITHUB_OUTPUT');
if ($file === false || $file === '') {
    echo $outputs;
} elseif (file_put_contents($file, $outputs, FILE_APPEND) === false) {
    fail("Could not write the step outputs to {$file}.");
}
