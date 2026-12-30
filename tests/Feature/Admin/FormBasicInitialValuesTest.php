<?php

/**
 * This file is part of DixlaseInquiry.
 *
 * Copyright (C) 2026 exc-D inc. and Dixlase contributors
 * https://exc-d.com
 *
 * DixlaseInquiry is dual-licensed. You may use this file under either:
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

namespace Plugins\DixlaseInquiry\Tests\Feature\Admin;

use App\Enums\MemberRole;
use App\Models\Member;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;
use Plugins\DixlaseInquiry\App\Http\Controllers\Admin\DixlaseInquiryAdminController;
use Plugins\DixlaseInquiry\App\Models\DixlaseInquirySetting;
use Tests\TestCase;

/**
 * The form settings screen gets its initial values from the controller,
 * not from a @php block in the view (#131).
 */
class FormBasicInitialValuesTest extends TestCase
{
    use RefreshDatabase;

    private ?string $installedEnvBefore = null;

    private ?string $installedServerBefore = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installedEnvBefore = array_key_exists('INSTALLED', $_ENV) ? (string) $_ENV['INSTALLED'] : null;
        $this->installedServerBefore = array_key_exists('INSTALLED', $_SERVER) ? (string) $_SERVER['INSTALLED'] : null;

        $_ENV['INSTALLED'] = 'true';
        $_SERVER['INSTALLED'] = 'true';

        Artisan::call('migrate', [
            '--path' => 'plugins/DixlaseInquiry/database/migrations',
            '--realpath' => false,
        ]);

        $this->app['view']->addNamespace('dixlase-inquiry', base_path('plugins/DixlaseInquiry/resources/views'));
        $this->app['translator']->addNamespace('dixlase-inquiry', base_path('plugins/DixlaseInquiry/lang'));

        // The admin routes are not loaded in this harness; the controller
        // only needs the preview route's URL.
        Route::post('/inquiry-preview-stub', fn () => '')
            ->name('dixlase-inquiry::admin.inquiry.settings.form-basic.preview.store');
        app('router')->getRoutes()->refreshNameLookups();

        $this->actingAs(Member::factory()->create(['role' => MemberRole::ADMIN]), 'member');
    }

    /**
     * @return array<string, mixed>
     */
    private function viewData(array $oldInput = []): array
    {
        $session = $this->app['session.store'];
        $session->put('_old_input', $oldInput);
        request()->setLaravelSession($session);

        $view = app(DixlaseInquiryAdminController::class)->settingsFormBasic();
        $this->assertInstanceOf(View::class, $view);

        return $view->getData();
    }

    protected function tearDown(): void
    {
        if ($this->installedEnvBefore === null) {
            unset($_ENV['INSTALLED']);
        } else {
            $_ENV['INSTALLED'] = $this->installedEnvBefore;
        }
        if ($this->installedServerBefore === null) {
            unset($_SERVER['INSTALLED']);
        } else {
            $_SERVER['INSTALLED'] = $this->installedServerBefore;
        }
        parent::tearDown();
    }

    public function test_the_controller_passes_the_stored_settings(): void
    {
        DixlaseInquirySetting::set('form_heading', 'Stored heading');
        DixlaseInquirySetting::set('show_phone', '0');

        $data = $this->viewData();
        $initial = $data['formBasicInitial'];

        $this->assertSame(route('dixlase-inquiry::admin.inquiry.settings.form-basic.preview.store'), $data['formBasicPreviewUrl']);
        $this->assertSame('Stored heading', $initial['formHeading']);
        $this->assertSame('0', $initial['showPhone']);
        $this->assertIsArray($initial['labels']);
        $this->assertIsString($initial['defaultLocale']);
    }

    public function test_old_input_wins_after_a_validation_error(): void
    {
        DixlaseInquirySetting::set('form_heading', 'Stored heading');

        $initial = $this->viewData(['form_heading' => 'Typed heading'])['formBasicInitial'];

        $this->assertSame('Typed heading', $initial['formHeading']);
    }

    public function test_the_view_builds_no_values_itself(): void
    {
        $view = (string) file_get_contents(base_path('plugins/DixlaseInquiry/resources/views/admin/inquiry/settings/form-basic.blade.php'));

        $this->assertStringNotContainsString('@php', $view);
        $this->assertStringContainsString('{{ Js::from($formBasicInitial) }}', $view);
    }
}
