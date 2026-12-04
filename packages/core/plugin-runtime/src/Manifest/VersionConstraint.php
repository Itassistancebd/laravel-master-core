<?php

namespace MasterCore\PluginRuntime\Manifest;

/** A dependency-free, fail-closed subset of Composer constraint syntax. */
final class VersionConstraint
{
    public static function isVersion(string $version): bool
    {
        $identifier = '(?:0|[1-9]\\d*|[0-9A-Za-z-]*[A-Za-z-][0-9A-Za-z-]*)';
        return preg_match('/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)(?:-('.$identifier.'(?:\\.'.$identifier.')*))?(?:\\+([0-9A-Za-z-]+(?:\\.[0-9A-Za-z-]+)*))?$/D', $version) === 1;
    }

    public static function isConstraint(string $constraint): bool
    {
        return self::parse($constraint) !== null;
    }

    public static function satisfies(string $version, string $constraint): bool
    {
        if (! self::isVersion($version)) {
            return false;
        }

        $branches = self::parse($constraint);
        if ($branches === null) {
            return false;
        }

        foreach ($branches as $terms) {
            $matches = true;
            foreach ($terms as [$operator, $target, $upperExclusive]) {
                $comparison = self::compareVersions($version, $target);
                if (! self::compare($comparison, $operator) || ($upperExclusive !== null && self::compareVersions($version, $upperExclusive) >= 0)) {
                    $matches = false;
                    break;
                }
            }
            if ($matches) {
                return true;
            }
        }

        return false;
    }

    /** @return list<list<array{string, string, ?string}>>|null */
    private static function parse(string $constraint): ?array
    {
        $constraint = trim($constraint);
        if ($constraint === '' || strlen($constraint) > 128) {
            return null;
        }

        $branches = preg_split('/\s*\|\|\s*/', $constraint);
        if (! is_array($branches) || $branches === []) {
            return null;
        }

        $parsed = [];
        foreach ($branches as $branch) {
            $branch = trim($branch);
            if ($branch === '' || preg_match('/\A,|,\z|,\s*,/D', $branch) === 1) {
                return null;
            }
            $tokens = preg_split('/\s*,\s*|\s+/', $branch, -1, PREG_SPLIT_NO_EMPTY);
            if (! is_array($tokens) || $tokens === []) {
                return null;
            }
            $terms = [];
            foreach ($tokens as $token) {
                $term = self::parseTerm($token);
                if ($term === null) {
                    return null;
                }
                $terms[] = $term;
            }
            $parsed[] = $terms;
        }

        return $parsed;
    }

    /** @return array{string, string, ?string}|null */
    private static function parseTerm(string $term): ?array
    {
        if (in_array($term, ['*', 'x', 'X'], true)) {
            return ['>=', '0.0.0', null];
        }

        if (! preg_match('/^(\^|~|>=|<=|>|<|=)?(.*)$/D', $term, $matches)) {
            return null;
        }
        $operator = $matches[1] !== '' ? $matches[1] : '=';
        $raw = $matches[2];
        if ($raw === '') {
            return null;
        }

        if (preg_match('/^(0|[1-9]\d*)(?:\.(0|[1-9]\d*|x|X|\*)){0,2}$/D', $raw)) {
            $parts = explode('.', strtolower($raw));
            $wildcardParts = array_keys(array_filter($parts, static fn (string $part): bool => $part === '*' || $part === 'x'));
            if ($wildcardParts !== []) {
                if (count($wildcardParts) !== 1 || $wildcardParts[0] !== count($parts) - 1 || $operator !== '=') {
                    return null;
                }
                $wildcardAt = $wildcardParts[0];
                $prefix = array_slice($parts, 0, $wildcardAt);
                if ($prefix === []) {
                    return ['>=', '0.0.0', null];
                }
                $lower = self::padVersion($prefix);
                $upperParts = $prefix;
                $last = count($upperParts) - 1;
                $upperParts[$last] = (string) ((int) $upperParts[$last] + 1);
                return ['>=', $lower, self::padVersion($upperParts)];
            }
            $normalized = self::padVersion($parts);
        } elseif (self::isVersion($raw)) {
            $normalized = $raw;
        } else {
            return null;
        }

        if ($operator === '^' || $operator === '~') {
            if (! self::isVersion($normalized)) {
                return null;
            }
            [$major, $minor, $patch] = array_map('intval', explode('.', explode('-', $normalized, 2)[0]));
            if ($operator === '^') {
                if ($major > 0) {
                    $upper = ($major + 1).'.0.0';
                } elseif ($minor > 0) {
                    $upper = '0.'.($minor + 1).'.0';
                } else {
                    $upper = '0.0.'.($patch + 1);
                }
            } else {
                $precision = substr_count($raw, '.');
                $upper = $precision < 2 ? ($major + 1).'.0.0' : $major.'.'.($minor + 1).'.0';
            }
            return ['>=', $normalized, $upper];
        }

        return [$operator, $normalized, null];
    }

    /** Compare the supported SemVer form without PHP's non-SemVer prerelease ordering. */
    private static function compareVersions(string $left, string $right): int
    {
        [$leftCore, $leftPrerelease] = self::splitVersion($left);
        [$rightCore, $rightPrerelease] = self::splitVersion($right);

        foreach (['major', 'minor', 'patch'] as $index => $_component) {
            $comparison = self::compareNumericIdentifiers($leftCore[$index], $rightCore[$index]);
            if ($comparison !== 0) {
                return $comparison;
            }
        }

        if ($leftPrerelease === null || $rightPrerelease === null) {
            return $leftPrerelease === $rightPrerelease ? 0 : ($leftPrerelease === null ? 1 : -1);
        }

        $length = min(count($leftPrerelease), count($rightPrerelease));
        for ($index = 0; $index < $length; $index++) {
            $leftIdentifier = $leftPrerelease[$index];
            $rightIdentifier = $rightPrerelease[$index];
            $leftNumeric = ctype_digit($leftIdentifier);
            $rightNumeric = ctype_digit($rightIdentifier);

            if ($leftNumeric && $rightNumeric) {
                $comparison = self::compareNumericIdentifiers($leftIdentifier, $rightIdentifier);
            } elseif ($leftNumeric !== $rightNumeric) {
                $comparison = $leftNumeric ? -1 : 1;
            } else {
                $comparison = strcmp($leftIdentifier, $rightIdentifier) <=> 0;
            }

            if ($comparison !== 0) {
                return $comparison;
            }
        }

        return count($leftPrerelease) <=> count($rightPrerelease);
    }

    /** @return array{array{string,string,string},?list<string>} */
    private static function splitVersion(string $version): array
    {
        $withoutBuild = explode('+', $version, 2)[0];
        $parts = explode('-', $withoutBuild, 2);
        $core = explode('.', $parts[0]);

        return [
            [$core[0], $core[1], $core[2]],
            isset($parts[1]) ? explode('.', $parts[1]) : null,
        ];
    }

    private static function compareNumericIdentifiers(string $left, string $right): int
    {
        $lengthComparison = strlen($left) <=> strlen($right);
        if ($lengthComparison !== 0) {
            return $lengthComparison;
        }

        return strcmp($left, $right) <=> 0;
    }

    private static function padVersion(array $parts): string
    {
        while (count($parts) < 3) {
            $parts[] = '0';
        }
        return implode('.', $parts);
    }

    private static function compare(int $comparison, string $operator): bool
    {
        return match ($operator) {
            '=' => $comparison === 0,
            '>' => $comparison > 0,
            '>=' => $comparison >= 0,
            '<' => $comparison < 0,
            '<=' => $comparison <= 0,
            default => false,
        };
    }
}
