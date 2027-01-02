<?php

/**
 * This file is part of Dixlase Inquiry.
 *
 * Copyright (C) 2026 exc-D inc. and Dixlase contributors
 * https://exc-d.com
 *
 * Dixlase Inquiry is dual-licensed. You may use this file under either:
 *
 *   (a) the GNU General Public License version 3, as published
 *       by the Free Software Foundation; or
 *
 *   (b) a commercial license agreement obtained from exc-D inc.
 *
 * Unless you have entered into a commercial license agreement, this
 * file is governed by the GPL terms below.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, version 3 of the License.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace Plugins\DixlaseInquiry\App\Support;

use App\Contracts\I18n\EnabledLocales;
use App\Helpers\LocaleHelper;
use Throwable;

/**
 * Decides the form's locales, following the site's translation provider.
 *
 * When an extension binds core's EnabledLocales contract, the form's
 * selectable locales and the "auto" resolution follow its settings, read
 * through LocaleHelper. When none does, the form falls back to the inquiry
 * plugin's static config and the site's primary locale from core.
 */
class InquiryLocaleSupport
{
    /**
     * Whether a translation provider is active on this site.
     *
     * LocaleHelper answers for a single-language site when nothing is bound.
     * The form has its own fallback for that case, so it asks the container.
     */
    public static function multilingualEnabled(): bool
    {
        return app()->bound(EnabledLocales::class);
    }

    /**
     * Locales selectable as form language.
     *
     * Priority:
     *   1. The translation provider's enabled locales (when active)
     *   2. config('dixlase-inquiry.locales') fallback
     *   3. LocaleHelper::supportedLocales()
     *
     * @return list<string>
     */
    public static function enabledLocales(): array
    {
        if (self::multilingualEnabled()) {
            try {
                return LocaleHelper::enabledLocales();
            } catch (Throwable) {
                // Fall through to fallback paths.
            }
        }

        $configured = config('dixlase-inquiry.locales');
        if (is_array($configured) && ! empty($configured)) {
            return array_values($configured);
        }

        return LocaleHelper::supportedLocales();
    }

    /**
     * Locale used when the form is rendered at the root URL with `lang='auto'`.
     *
     * - Multilingual active: the default locale the operator pinned, if any;
     *   otherwise the site's basic-settings primary locale.
     * - Multilingual inactive: the site's basic-settings primary locale.
     */
    public static function resolvedDefaultLocale(): string
    {
        if (self::multilingualEnabled()) {
            try {
                if (LocaleHelper::defaultLocaleIsPinned()) {
                    return LocaleHelper::defaultEnabledLocale();
                }
            } catch (Throwable) {
                // Fall through.
            }
        }

        try {
            return LocaleHelper::getSiteDefaultLocale();
        } catch (Throwable) {
            return app()->getLocale();
        }
    }

    /**
     * Effective locale for a given form `lang` setting.
     *
     * - Explicit value (e.g. 'ja', 'en') → returned as-is.
     * - 'auto' with multilingual active → defers to `app()->getLocale()`,
     *   which the core SetFrontLocale middleware has already cascaded through
     *   URL prefix → cookie → Accept-Language → multilingual default → site
     *   primary.
     * - 'auto' without multilingual → bypasses Accept-Language and uses the
     *   site's basic-settings default, so a single-language site never serves
     *   the form in a non-site language just because the visitor's browser
     *   prefers it.
     */
    public static function resolveFormLocale(string $langSetting): string
    {
        if ($langSetting !== 'auto' && $langSetting !== '') {
            return $langSetting;
        }

        if (self::multilingualEnabled()) {
            return app()->getLocale();
        }

        try {
            return LocaleHelper::getSiteDefaultLocale();
        } catch (Throwable) {
            // Site context may be unavailable in CLI/queue/test contexts.
            return app()->getLocale();
        }
    }

    /**
     * Options for the form-language `<select>` in admin settings.
     * 'auto' is always present as the first entry.
     *
     * @return array<string, string>
     */
    public static function langSelectOptions(): array
    {
        $options = [
            'auto' => __('dixlase-inquiry::admin/inquiry/settings/form-basic.lang_auto'),
        ];

        foreach (self::enabledLocales() as $locale) {
            $options[$locale] = LocaleHelper::getLocaleName($locale, native: true);
        }

        return $options;
    }
}
