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

use App\Captcha\CaptchaDriver;
use App\Captcha\CaptchaResult;
use App\Models\CaptchaEnabledForm;
use App\Models\SecuritySetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ViewErrorBag;
use Plugins\DixlaseInquiry\App\Shortcodes\DixlaseInquiryFormShortcode;
use Tests\TestCase;

/**
 * The [inquiry] shortcode and the @inquiry directive render the embedded form,
 * which posts to inquiry.embed.send. That endpoint requires a CAPTCHA token
 * whenever CAPTCHA is on for dixlase-inquiry.inquiry_contact, so the form has
 * to draw the widget for that key, or no shortcode form could ever be sent.
 */
class ShortcodeFormCaptchaTest extends TestCase
{
    use RefreshDatabase;

    private const WIDGET_MARKER = 'data-test-captcha-widget';

    protected function setUp(): void
    {
        parent::setUp();

        $this->app['view']->addNamespace('dixlase-inquiry', base_path('plugins/DixlaseInquiry/resources/views'));
        $this->app['translator']->addNamespace('dixlase-inquiry', base_path('plugins/DixlaseInquiry/lang'));
        // Outside a request no middleware shares the error bag the form reads.
        $this->app['view']->share('errors', new ViewErrorBag());
        // The plugin's routes are not loaded in a unit test; the form only
        // needs the name of the endpoint it posts to.
        Route::post('/inquiry/embed/send', fn () => null)->name('inquiry.embed.send');
        Route::getRoutes()->refreshNameLookups();

        $this->app->instance(CaptchaDriver::class, new class(self::WIDGET_MARKER) implements CaptchaDriver
        {
            /** @var array<string, mixed> */
            public array $lastOptions = [];

            public function __construct(private string $marker) {}

            public function renderScript(): string
            {
                return '';
            }

            public function renderWidget(array $options = []): string
            {
                $this->lastOptions = $options;

                return '<div '.$this->marker.' data-action="'.e($options['action'] ?? '').'"></div>';
            }

            public function verify(Request $request): CaptchaResult
            {
                throw new \LogicException('Not used by these tests.');
            }

            public function rules(): array
            {
                return [];
            }

            public function isEnabled(): bool
            {
                return true;
            }

            public function cspDirectives(): array
            {
                return [];
            }
        });
    }

    private function turnCaptchaOn(): void
    {
        SecuritySetting::setValue('captcha_enabled', true);
        SecuritySetting::setValue('captcha_authentication_result', true);
        CaptchaEnabledForm::create([
            'form_key' => 'dixlase-inquiry.inquiry_contact',
            'enabled' => true,
        ]);
    }

    public function test_the_shortcode_form_draws_the_widget_when_captcha_is_on(): void
    {
        $this->turnCaptchaOn();

        $html = app(DixlaseInquiryFormShortcode::class)->render();

        $this->assertFormRendered($html);
        $this->assertStringContainsString(self::WIDGET_MARKER, $html);
        $this->assertStringContainsString(
            'data-action="dixlase-inquiry.inquiry_contact"',
            $html,
            'The widget must carry the action embedSend() verifies the token against.'
        );
    }

    public function test_the_shortcode_form_draws_no_widget_when_captcha_is_off(): void
    {
        $html = app(DixlaseInquiryFormShortcode::class)->render();

        $this->assertFormRendered($html);
        $this->assertStringNotContainsString(self::WIDGET_MARKER, $html);
    }

    /**
     * render() turns an exception into an HTML comment, which would satisfy a
     * "no widget" assertion on its own. Make sure the form itself was drawn.
     */
    private function assertFormRendered(string $html): void
    {
        $this->assertStringNotContainsString('Inquiry form error', $html);
        $this->assertStringContainsString(route('inquiry.embed.send'), $html);
    }
}
