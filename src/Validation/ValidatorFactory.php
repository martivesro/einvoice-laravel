<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel\Validation;

use Martive\EInvoice\Country\CountryProfile;
use Martive\EInvoice\Country\CountryProfiles;
use Martive\EInvoice\Validation\CountryRules;
use Martive\EInvoice\Validation\RuleSet;
use Martive\EInvoice\Validation\Validator;
use Martive\EInvoiceLaravel\ConfigurationException;

/**
 * Builds the CountryProfiles registry and the Validator from the
 * configuration and the tagged bindings. Used by the service provider only.
 *
 * @internal
 */
final class ValidatorFactory
{
    public const PRESET_PEPPOL = 'peppol';
    public const PRESET_EN16931 = 'en16931';

    /**
     * The library's built-in profiles, then the given ones in order. A
     * profile for a country that already has one replaces it, as
     * CountryProfiles::withAll() does.
     *
     * @param iterable<mixed> $profiles
     */
    public static function countryProfiles(iterable $profiles): CountryProfiles
    {
        $checked = [];
        foreach ($profiles as $profile) {
            if (!$profile instanceof CountryProfile) {
                throw new ConfigurationException(\sprintf('A country profile must implement %s, %s given.', CountryProfile::class, \get_debug_type($profile)));
            }
            $checked[] = $profile;
        }

        return CountryProfiles::builtIn()->withAll($checked);
    }

    /**
     * @param iterable<mixed> $extraRuleSets appended after the preset and the sanity rules, except
     *                                     a country's rule set (CountryRules::isCountryOnly()):
     *                                     its profile runs it, appended it would run for every invoice
     */
    public static function validator(
        string $preset,
        CountryProfiles $profiles,
        ?RuleSet $sanityRules,
        iterable $extraRuleSets,
    ): Validator {
        $validator = match ($preset) {
            self::PRESET_PEPPOL => Validator::default($profiles),
            self::PRESET_EN16931 => Validator::en16931(),
            default => throw new ConfigurationException(\sprintf(
                'The option "einvoice.validation.preset" must be "%s" or "%s", "%s" given.',
                self::PRESET_PEPPOL,
                self::PRESET_EN16931,
                $preset,
            )),
        };
        if ($sanityRules !== null) {
            $validator = $validator->with($sanityRules);
        }

        $extra = [];
        foreach ($extraRuleSets as $ruleSet) {
            if (!$ruleSet instanceof RuleSet) {
                throw new ConfigurationException(\sprintf('A rule set must implement %s, %s given.', RuleSet::class, \get_debug_type($ruleSet)));
            }
            if (!CountryRules::isCountryOnly($ruleSet)) {
                $extra[] = $ruleSet;
            }
        }

        return $validator->with(...$extra);
    }
}
