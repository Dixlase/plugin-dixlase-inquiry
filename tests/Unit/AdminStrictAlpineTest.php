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
 * The inquiry list, trash and form settings screens must keep to what the
 * strict (CSP) Alpine build can evaluate: registered components instead of
 * x-data literals with methods, one expression per directive, no x-html and
 * no bare window helpers (#127).
 */
class AdminStrictAlpineTest extends TestCase
{
    private function view(string $relative): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2).'/resources/views/admin/inquiry/'.$relative);
    }

    public function test_the_list_uses_a_registered_component_and_stores(): void
    {
        $index = $this->view('index.blade.php');

        $this->assertStringContainsString('x-data="inquiryIndex"', $index);
        $this->assertStringContainsString('x-effect="syncBulkStore()"', $index);
        $this->assertStringContainsString("Alpine.store('inquiryDelete'", $index);
        $this->assertStringContainsString("Alpine.store('inquiryBulk'", $index);
        $this->assertStringContainsString("Alpine.data('inquiryIndex'", $index);
        $this->assertStringNotContainsString('x-init=', $index);
        $this->assertStringNotContainsString('@click="openModal(', $index);
    }

    public function test_the_trash_opens_its_modals_through_the_magic(): void
    {
        $trash = $this->view('trash.blade.php');

        $this->assertStringNotContainsString('@click="openModal(', $trash);
        $this->assertSame(3, substr_count($trash, '@click="$openModal('));
    }

    public function test_the_form_settings_use_a_registered_component(): void
    {
        $settings = $this->view('settings/form-basic.blade.php');

        $this->assertStringContainsString('x-data="inquiryFormBasicSettings"', $settings);
        $this->assertStringContainsString("Alpine.data('inquiryFormBasicSettings'", $settings);
        $this->assertStringContainsString('<script @cspNonce>', $settings);
    }

    public function test_the_preview_shows_the_description_as_text(): void
    {
        $preview = $this->view('partials/form-preview.blade.php');

        $this->assertStringNotContainsString('x-html=', $preview);
        $this->assertStringContainsString('x-text="formDescription"', $preview);
        $this->assertStringContainsString('whitespace-pre-line', $preview);
    }
}
