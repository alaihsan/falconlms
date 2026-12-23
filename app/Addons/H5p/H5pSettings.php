<?php

namespace App\Addons\H5p;

use App\Models\H5pPackage;
use App\Support\Settings;

/**
 * Global defaults (configured by admins) and per-content effective settings
 * for the H5P add-on, mirroring H5P.com Organization + Content Settings.
 */
final class H5pSettings
{
    private const string KEY = 'addon_h5p';

    /** @var list<string> */
    public const array SCORING_MODES = ['best', 'first', 'last', 'none'];

    /** @var list<string> */
    public const array RESUME_MODES = ['always', 'never', 'author_on', 'author_off'];

    /**
     * @return array{
     *     scoring_mode: string,
     *     resume_mode: string,
     *     allow_download: bool,
     *     show_copyright: bool,
     *     show_attempts: bool,
     *     show_learner_report: bool,
     *     allow_student_authoring: bool,
     *     custom_css: string,
     * }
     */
    public static function global(): array
    {
        $saved = Settings::get(self::KEY, []);
        $saved = is_array($saved) ? $saved : [];

        return [
            'scoring_mode' => is_string($saved['scoring_mode'] ?? null) && in_array($saved['scoring_mode'], self::SCORING_MODES, true)
                ? $saved['scoring_mode']
                : 'best',
            'resume_mode' => is_string($saved['resume_mode'] ?? null) && in_array($saved['resume_mode'], self::RESUME_MODES, true)
                ? $saved['resume_mode']
                : 'author_on',
            'allow_download' => (bool) ($saved['allow_download'] ?? true),
            'show_copyright' => (bool) ($saved['show_copyright'] ?? true),
            'show_attempts' => (bool) ($saved['show_attempts'] ?? true),
            'show_learner_report' => (bool) ($saved['show_learner_report'] ?? true),
            'allow_student_authoring' => (bool) ($saved['allow_student_authoring'] ?? false),
            'custom_css' => is_string($saved['custom_css'] ?? null) ? $saved['custom_css'] : '',
        ];
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public static function saveGlobal(array $values): void
    {
        Settings::put([
            self::KEY => [
                'scoring_mode' => $values['scoring_mode'] ?? 'best',
                'resume_mode' => $values['resume_mode'] ?? 'author_on',
                'allow_download' => (bool) ($values['allow_download'] ?? true),
                'show_copyright' => (bool) ($values['show_copyright'] ?? true),
                'show_attempts' => (bool) ($values['show_attempts'] ?? true),
                'show_learner_report' => (bool) ($values['show_learner_report'] ?? true),
                'allow_student_authoring' => (bool) ($values['allow_student_authoring'] ?? false),
                'custom_css' => is_string($values['custom_css'] ?? null) ? trim($values['custom_css']) : '',
            ],
        ]);
    }

    /**
     * Compute effective settings for one H5P package, merging global policies
     * with per-content overrides.
     *
     * @return array{
     *     scoring_mode: string,
     *     resume_mode: string,
     *     max_attempts: int|null,
     *     resume_enabled: bool,
     *     allow_download: bool,
     *     show_copyright: bool,
     *     show_attempts: bool,
     *     show_learner_report: bool,
     *     custom_css: string,
     * }
     */
    public static function effective(?H5pPackage $package): array
    {
        $global = self::global();
        $local = is_array($package?->settings) ? $package->settings : [];

        $resumeEnabled = match ($global['resume_mode']) {
            'always' => true,
            'never' => false,
            'author_on' => (bool) ($local['resume_enabled'] ?? true),
            default => (bool) ($local['resume_enabled'] ?? false),
        };

        $scoringMode = is_string($local['scoring_mode'] ?? null) && in_array($local['scoring_mode'], self::SCORING_MODES, true)
            ? $local['scoring_mode']
            : $global['scoring_mode'];

        $maxAttempts = isset($local['max_attempts']) && is_numeric($local['max_attempts']) && (int) $local['max_attempts'] > 0
            ? (int) $local['max_attempts']
            : null;

        return [
            'scoring_mode' => $scoringMode,
            'resume_mode' => $global['resume_mode'],
            'max_attempts' => $maxAttempts,
            'resume_enabled' => $resumeEnabled,
            'allow_download' => array_key_exists('allow_download', $local)
                ? (bool) $local['allow_download']
                : $global['allow_download'],
            'show_copyright' => array_key_exists('show_copyright', $local)
                ? (bool) $local['show_copyright']
                : $global['show_copyright'],
            'show_attempts' => array_key_exists('show_attempts', $local)
                ? (bool) $local['show_attempts']
                : $global['show_attempts'],
            'show_learner_report' => array_key_exists('show_learner_report', $local)
                ? (bool) $local['show_learner_report']
                : $global['show_learner_report'],
            'custom_css' => $global['custom_css'],
        ];
    }
}
