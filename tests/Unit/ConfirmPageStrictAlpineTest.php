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


namespace Plugins\DixlaseInquiry\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The confirmation page's Back button must work under the strict
 * (@alpinejs/csp) Alpine build, whose parser cannot reach browser
 * globals such as `history` (#126).
 */
class ConfirmPageStrictAlpineTest extends TestCase
{
    private function pluginPath(string $relative): string
    {
        return dirname(__DIR__, 2).'/'.$relative;
    }

    public function test_the_back_button_calls_a_registered_component_method(): void
    {
        $view = (string) file_get_contents($this->pluginPath('resources/views/front/inquiries/confirm.blade.php'));

        $this->assertStringNotContainsString('@click="history.back()"', $view);
        $this->assertStringContainsString('x-data="inquiryConfirm"', $view);
        $this->assertStringContainsString('@click="goBack()"', $view);
    }

    public function test_the_component_is_registered_before_alpine_starts(): void
    {
        $view = (string) file_get_contents($this->pluginPath('resources/views/front/inquiries/confirm.blade.php'));

        $this->assertStringContainsString('<script @cspNonce>', $view);
        $this->assertStringContainsString("addEventListener('alpine:init'", $view);
        $this->assertStringContainsString("Alpine.data('inquiryConfirm'", $view);
    }
}
