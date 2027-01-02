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

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Plugins\DixlaseInquiry\App\Http\Controllers\Front\DixlaseInquiryFrontController;
use Plugins\DixlaseInquiry\App\Models\DixlaseInquirySetting;
use Tests\TestCase;

/**
 * After a send without JavaScript, embedSend() goes back to the page named in
 * `redirect_url`, as long as it is a page of this site (#140).
 */
class EmbedRedirectTargetTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/test-embed-send';

    protected function setUp(): void
    {
        parent::setUp();

        // Core sends every request of a site that is not installed yet, as
        // the test database is, to the installer.
        $this->withoutMiddleware();

        $this->app['view']->addNamespace('dixlase-inquiry', base_path('plugins/DixlaseInquiry/resources/views'));
        $this->app['translator']->addNamespace('dixlase-inquiry', base_path('plugins/DixlaseInquiry/lang'));
        // The plugin's own routes are not loaded in this harness.
        Route::post(self::ENDPOINT, [DixlaseInquiryFrontController::class, 'embedSend']);

        DixlaseInquirySetting::set('admin_email', 'admin@example.com');
        DixlaseInquirySetting::set('auto_reply_enabled', '0');
    }

    /** @return array<string, array{string, string}> */
    public static function sameSiteTargets(): array
    {
        return [
            'absolute URL' => ['{site}/contact?from=menu#inquiry', '{site}/contact?from=menu#inquiry'],
            'relative path' => ['/contact#inquiry', '{site}/contact#inquiry'],
        ];
    }

    #[DataProvider('sameSiteTargets')]
    public function test_a_page_of_this_site_is_used(string $target, string $expected): void
    {
        Mail::fake();

        $this->send($this->expand($target))
            ->assertRedirect($this->expand($expected))
            ->assertSessionHas('inquiry_success', true);
    }

    /** @return array<string, array{mixed}> */
    public static function otherTargets(): array
    {
        return [
            'another host' => ['https://other.example/page'],
            'another port' => ['{site}:8443/page'],
            'host that only starts like this one' => ['{site}.other.example/page'],
            'no scheme' => ['//other.example/page'],
            'backslash' => ['/\\other.example/page'],
            'control character' => ["/\t/other.example/page"],
            'not http' => ['ftp://localhost/page'],
            'not a string' => [['/contact']],
            'empty' => [''],
            'missing' => [null],
        ];
    }

    #[DataProvider('otherTargets')]
    public function test_anything_else_returns_to_the_page_the_form_was_on(mixed $target): void
    {
        Mail::fake();

        $this->send($this->expand($target), url('/form-page'))
            ->assertRedirect(url('/form-page'))
            ->assertSessionHas('inquiry_success', true);
    }

    public function test_the_home_page_is_used_when_the_previous_page_is_not_on_this_site(): void
    {
        Mail::fake();

        $this->send('https://other.example/page', 'https://other.example/form')->assertRedirect(url('/'));
    }

    public function test_the_home_page_is_used_when_there_is_no_previous_page(): void
    {
        Mail::fake();

        $this->send('https://other.example/page')->assertRedirect(url('/'));
    }

    public function test_the_failure_redirect_follows_the_same_rule(): void
    {
        // Nothing is stored by default, so a failed admin mail is a failed send.
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('mail is down'));

        $this->send('https://other.example/page', url('/form-page'))
            ->assertRedirect(url('/form-page'))
            ->assertSessionHasErrors('message');

        $this->send('/contact#inquiry', url('/form-page'))
            ->assertRedirect(url('/contact#inquiry'))
            ->assertSessionHasErrors('message');
    }

    private function expand(mixed $value): mixed
    {
        return is_string($value) ? str_replace('{site}', url('/'), $value) : $value;
    }

    private function send(mixed $target, ?string $referer = null): TestResponse
    {
        return $this->post(self::ENDPOINT, [
            'last_name' => 'Yamada',
            'first_name' => 'Taro',
            'email' => 'visitor@example.com',
            'email_confirmation' => 'visitor@example.com',
            'message' => 'Hello',
            'privacy_agreed' => '1',
            'redirect_url' => $target,
        ], $referer !== null ? ['Referer' => $referer] : []);
    }
}
