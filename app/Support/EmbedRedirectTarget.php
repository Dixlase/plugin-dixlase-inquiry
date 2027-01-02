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

/**
 * Decides which page the embedded form returns to after a send without
 * JavaScript.
 *
 * The form posts the page it was on as `redirect_url`. Only a page of this
 * site is used: a path, or an absolute URL with the site's host. Anything else
 * falls back to the page the request came from, then to the home page.
 */
class EmbedRedirectTarget
{
    /**
     * @param  mixed  $target  The submitted `redirect_url`, in whatever shape it arrived.
     */
    public static function resolve(mixed $target): string
    {
        foreach ([$target, url()->previous(url('/'))] as $candidate) {
            if (self::isOnThisSite($candidate)) {
                return $candidate;
            }
        }

        return url('/');
    }

    /**
     * Whether the value is a path on this site, or an absolute URL to it.
     *
     * @phpstan-assert-if-true string $url
     */
    private static function isOnThisSite(mixed $url): bool
    {
        // Browsers read a backslash as a slash and drop control characters,
        // so neither may reach a check made on the written form.
        if (! is_string($url) || $url === '' || preg_match('/[\x00-\x20\x7F\\\\]/', $url) === 1) {
            return false;
        }

        if (str_starts_with($url, '/')) {
            return ! str_starts_with($url, '//');
        }

        $target = parse_url($url);
        $site = parse_url(url('/'));

        if (! is_array($target) || ! is_array($site) || ! isset($target['scheme'], $target['host'], $site['host'])) {
            return false;
        }

        return in_array(strtolower($target['scheme']), ['http', 'https'], true)
            && strcasecmp($target['host'], $site['host']) === 0
            && ($target['port'] ?? null) === ($site['port'] ?? null);
    }
}
