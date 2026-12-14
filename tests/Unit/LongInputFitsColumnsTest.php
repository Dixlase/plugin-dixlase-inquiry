<?php

/**
 * This file is part of the Dixlase Inquiry plugin.
 *
 * Copyright (C) 2026 exc-D inc. and Dixlase contributors
 * https://exc-d.com
 */

namespace Plugins\DixlaseInquiry\Tests\Unit;

/**
 * inquiry.send is the only unauthenticated write endpoint this plugin exposes.
 * It used to take a bare Illuminate\Http\Request and call $request->all(), so
 * nothing was validated: no required fields, no length limits, no type checks,
 * and -- because the Form Request is what pulls in VerifiesCaptcha -- no
 * CAPTCHA either. The auto-reply mails an address taken straight from the
 * submission, so an unvalidated endpoint also made the site a relay that could
 * be pointed at arbitrary recipients.
 *
 * The route is registered only when use_single_page is off, which is a
 * supported admin toggle rather than an exotic configuration. These tests pin
 * the validation regardless of the current setting.
 */

namespace Plugins\DixlaseInquiry\Tests\Unit;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Plugins\DixlaseInquiry\App\Http\Controllers\Front\DixlaseInquiryFrontController;
use Plugins\DixlaseInquiry\App\Http\Requests\DixlaseInquirySubmitRequest;
use Plugins\DixlaseInquiry\App\Http\Requests\Front\DixlaseInquiryEmbedSendRequest;
use ReflectionMethod;
use Tests\TestCase;

/**
 * A stored inquiry must fit its columns, or MySQL / MariaDB refuse the insert
 * and the visitor gets a 500 instead of a validation message (#115). SQLite
 * does not enforce string lengths, so these pin the limits themselves rather
 * than relying on an insert to fail.
 */
class LongInputFitsColumnsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The two name parts are joined with a space into `name` (string, 255).
     */
    public function test_the_joined_name_cannot_exceed_the_column(): void
    {
        foreach ([DixlaseInquirySubmitRequest::class, DixlaseInquiryEmbedSendRequest::class] as $class) {
            $rules = (new $class)->rules();
            $data = [
                'last_name' => str_repeat('a', 128),
                'first_name' => str_repeat('b', 127),
            ];

            $errors = Validator::make($data, [
                'last_name' => $rules['last_name'],
                'first_name' => $rules['first_name'],
            ])->errors();

            $this->assertTrue($errors->has('last_name'), "{$class} must refuse a last name longer than 127.");
            $this->assertFalse($errors->has('first_name'), "{$class} must accept a first name of 127.");
        }
    }

    /**
     * The form page and the embedded form take the same message length.
     */
    public function test_the_message_is_limited_on_both_forms(): void
    {
        foreach ([DixlaseInquirySubmitRequest::class, DixlaseInquiryEmbedSendRequest::class] as $class) {
            $rules = (new $class)->rules();

            $this->assertTrue(
                Validator::make(['message' => str_repeat('m', 5001)], ['message' => $rules['message']])->fails(),
                "{$class} must refuse a message longer than 5000."
            );
        }
    }

    /**
     * The User-Agent header has no length limit of its own.
     */
    public function test_the_user_agent_is_cut_to_the_column(): void
    {
        $controller = new DixlaseInquiryFrontController;
        $method = new ReflectionMethod($controller, 'storableUserAgent');

        $this->assertSame(255, mb_strlen($method->invoke($controller, str_repeat('ü', 1000))));
        $this->assertSame('Mozilla/5.0', $method->invoke($controller, 'Mozilla/5.0'));
        $this->assertNull($method->invoke($controller, null));
    }
}
