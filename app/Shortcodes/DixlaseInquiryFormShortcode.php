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

namespace Plugins\DixlaseInquiry\App\Shortcodes;

use App\Contracts\PluginIntegration\PrivacyPolicyProviderInterface;
use App\Helpers\CaptchaHelper;
use Plugins\DixlaseInquiry\App\Models\DixlaseInquirySetting;
use Plugins\DixlaseInquiry\App\Support\InquiryLocaleSupport;

class DixlaseInquiryFormShortcode
{
    /**
     * The `captcha.forms` key the embedded form is verified against. It must
     * match DixlaseInquiryEmbedSendRequest::captchaFormKey(): the form posts to
     * inquiry.embed.send, which requires a token whenever CAPTCHA is on for
     * this key, so a form rendered without the widget could never be sent.
     */
    private const CAPTCHA_FORM_KEY = 'dixlase-inquiry.inquiry_contact';

    /**
     * ショートコードをレンダリング
     *
     * @param  array<string, mixed>  $attributes  ショートコードの属性
     * @param  string|null  $content  ショートコードの内容
     */
    public function render(array $attributes = [], ?string $content = null): string
    {
        // 問い合わせ設定を取得
        $settings = DixlaseInquirySetting::getSettings();

        // Apply the form locale through the central resolver so multilingual
        // plugin settings and the site's basic-settings default are honoured.
        app()->setLocale(InquiryLocaleSupport::resolveFormLocale($settings->lang ?? 'auto'));

        // プライバシーポリシーURLを解決
        $privacyUrl = $this->resolvePrivacyPolicyUrl($settings);

        // 性別オプション配列
        $genderOptions = [
            ['value' => 'male', 'label' => __('dixlase-inquiry::front.form.gender_male'), 'icon' => 'fas fa-mars', 'color' => 'blue'],
            ['value' => 'female', 'label' => __('dixlase-inquiry::front.form.gender_female'), 'icon' => 'fas fa-venus', 'color' => 'red'],
            ['value' => 'other', 'label' => __('dixlase-inquiry::front.form.gender_other'), 'icon' => 'fas fa-genderless', 'color' => 'purple'],
            ['value' => 'prefer_not_to_say', 'label' => __('dixlase-inquiry::front.form.gender_prefer_not_to_say'), 'icon' => 'fas fa-user-secret', 'color' => 'gray'],
        ];

        // 都道府県リスト
        $prefectureList = __('dixlase-inquiry::front.prefectures');
        $prefectures = [];
        if (is_array($prefectureList)) {
            foreach ($prefectureList as $name) {
                $prefectures[$name] = $name;
            }
        }

        // The widget is drawn with the same action its token is checked
        // against when the form is sent.
        $captchaEnabled = CaptchaHelper::shouldShowCaptcha(self::CAPTCHA_FORM_KEY);
        $captchaWidget = $captchaEnabled ? CaptchaHelper::renderWidget(self::CAPTCHA_FORM_KEY) : null;

        // 埋め込みフォームをレンダリング
        try {
            return view('dixlase-inquiry::front.inquiries.embed-form', [
                'settings' => $settings,
                'attributes' => $attributes,
                'privacyUrl' => $privacyUrl,
                'genderOptions' => $genderOptions,
                'prefectures' => $prefectures,
                'captchaEnabled' => $captchaEnabled,
                'captchaWidget' => $captchaWidget,
            ])->render();
        } catch (\Exception $e) {
            \Log::error('InquiryFormShortcode render error: '.$e->getMessage());

            return '<!-- Inquiry form error: '.e($e->getMessage()).' -->';
        }
    }

    /**
     * プライバシーポリシーURLを解決
     */
    private function resolvePrivacyPolicyUrl(object $settings): ?string
    {
        if (app()->bound(PrivacyPolicyProviderInterface::class)) {
            $provider = app(PrivacyPolicyProviderInterface::class);
            if ($provider->isPrivacyPolicyEnabled()) {
                return $provider->getPrivacyPolicyUrl();
            }
        }

        return ! empty($settings->privacy_policy_url) ? $settings->privacy_policy_url : null;
    }
}
