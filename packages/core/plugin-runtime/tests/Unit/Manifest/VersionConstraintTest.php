<?php

namespace MasterCore\PluginRuntime\Tests\Unit\Manifest;

use MasterCore\PluginRuntime\Manifest\VersionConstraint;
use PHPUnit\Framework\TestCase;

final class VersionConstraintTest extends TestCase
{
    public function test_exact_and_partial_numeric_terms_are_zero_padded_exact_matches(): void
    {
        self::assertTrue(VersionConstraint::satisfies('1.2.0', '1.2'));
        self::assertTrue(VersionConstraint::satisfies('1.0.0', '=1'));
        self::assertFalse(VersionConstraint::satisfies('1.2.1', '1.2'));
        self::assertTrue(VersionConstraint::satisfies('1.2.3', '1.2.3'));
    }

    public function test_inclusive_and_exclusive_comparators_enforce_boundaries(): void
    {
        self::assertTrue(VersionConstraint::satisfies('1.0.0', '>=1.0.0'));
        self::assertFalse(VersionConstraint::satisfies('1.0.0', '>1.0.0'));
        self::assertTrue(VersionConstraint::satisfies('2.0.0', '<=2.0.0'));
        self::assertFalse(VersionConstraint::satisfies('2.0.0', '<2.0.0'));
        self::assertTrue(VersionConstraint::satisfies('1.5.0', '>=1.0 <2.0'));
        self::assertFalse(VersionConstraint::satisfies('2.0.0', '>=1.0 <2.0'));
    }

    public function test_caret_tilde_wildcard_conjunction_and_or_forms_match_the_bounded_parser(): void
    {
        self::assertTrue(VersionConstraint::satisfies('1.9.9', '^1.2'));
        self::assertFalse(VersionConstraint::satisfies('2.0.0', '^1.2'));
        self::assertTrue(VersionConstraint::satisfies('1.2.9', '~1.2'));
        self::assertTrue(VersionConstraint::satisfies('1.3.0', '~1.2'));
        self::assertFalse(VersionConstraint::satisfies('2.0.0', '~1.2'));
        self::assertTrue(VersionConstraint::satisfies('1.9.0', '1.*'));
        self::assertFalse(VersionConstraint::satisfies('2.0.0', '1.x'));
        self::assertTrue(VersionConstraint::satisfies('3.0.0', '1.0 || >=3.0'));
        self::assertTrue(VersionConstraint::satisfies('1.5.0', '>=1.0, <2.0'));
    }

    public function test_semver_prerelease_and_build_metadata_behavior_is_stable(): void
    {
        self::assertTrue(VersionConstraint::satisfies('1.0.0-1', '<1.0.0-alpha'));
        self::assertTrue(VersionConstraint::satisfies('1.0.0-alpha.2', '<1.0.0-alpha.10'));
        self::assertTrue(VersionConstraint::satisfies('1.0.0-alpha', '<1.0.0'));
        self::assertTrue(VersionConstraint::satisfies('1.0.0+one', '=1.0.0+two'));
        self::assertTrue(VersionConstraint::satisfies('1.0.0-beta', '>=1.0.0-beta'));
        self::assertFalse(VersionConstraint::satisfies('1.0.0-beta', '>=1.0.0'));
    }

    public function test_empty_malformed_and_unsupported_constraint_syntax_fails_closed(): void
    {
        foreach (['', ' ', '||1.0.0', '1.0.0||', '1.0.0,,2.0.0', ',1.0.0', '1.0.0,', '1.0.0, ,2.0.0', '!=1.0.0', '1.0.*.2', '^'] as $constraint) {
            self::assertFalse(VersionConstraint::isConstraint($constraint), $constraint);
            self::assertFalse(VersionConstraint::satisfies('1.0.0', $constraint), $constraint);
        }
    }

    public function test_unknown_runtime_api_constraint_does_not_match_current_api_version(): void
    {
        self::assertFalse(VersionConstraint::satisfies('1.0.0', '^2.0'));
        self::assertFalse(VersionConstraint::satisfies('1.0.0', 'not-an-api-range'));
    }
}
