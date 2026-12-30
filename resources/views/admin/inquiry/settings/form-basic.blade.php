{{--
This file is part of Dixlase Inquiry.

Copyright (C) 2026 exc-D inc. and Dixlase contributors
https://exc-d.com

Dixlase Inquiry is dual-licensed. You may use this file under either:

  (a) the GNU General Public License version 3, as published
      by the Free Software Foundation; or

  (b) a commercial license agreement obtained from exc-D inc.

Unless you have entered into a commercial license agreement, this
file is governed by the GPL terms below.

This program is free software: you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation, version 3 of the License.

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
GNU General Public License for more details.

You should have received a copy of the GNU General Public License
along with this program. If not, see <https://www.gnu.org/licenses/>.
--}}

@extends('layouts.admin')

@section('content')
<div class="mx-auto">
    <form id="form-basic-settings-form" action="{{ route('dixlase-inquiry::admin.inquiry.settings.form-basic.update') }}" method="POST" x-data="inquiryFormBasicSettings">
        @csrf

        {{-- Main content: Form preview --}}
        <h2 class="text-xl font-semibold mb-4">{{ __('dixlase-inquiry::admin/inquiry/settings/form-basic.form_preview') }}</h2>
        <div class="p-4 bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-lg">
            @include('dixlase-inquiry::admin.inquiry.partials.form-preview')
        </div>

        {{-- Right sidebar --}}
        @include('dixlase-inquiry::admin.inquiry.settings.partials._right-sidebar')

    </form>
</div>
@endsection

@section('save')
    <x-admin.save-button
        id_confirmation="confirmFormBasicSettingsModal"
        :label="__('common.save')"
        :title="__('dixlase-inquiry::admin/inquiry/settings/form-basic.confirm_title')"
        :message="__('dixlase-inquiry::admin/inquiry/settings/form-basic.confirm_message')"
        :confirm_label="__('common.save')"
        :cancel_label="__('common.cancel')"
        form="form-basic-settings-form"
    />
@endsection

@push('scripts')
    {{-- The settings form's state used to be an x-data literal with methods
         and a getter, which the strict (CSP) Alpine build cannot parse. It is
         registered here on alpine:init, before Alpine walks the page (#127). --}}
    <script @cspNonce>
        document.addEventListener('alpine:init', function () {
            var initial = {{ Js::from($formBasicInitial) }};
            var previewUrl = {{ Js::from($formBasicPreviewUrl) }};

            window.Alpine.data('inquiryFormBasicSettings', function () {
                var data = {
                    getLabel: function (key) {
                        var locale = this.selectedLocale === 'auto' ? this.defaultLocale : this.selectedLocale;
                        var labels = this.labels[locale];

                        return labels && labels[key] !== undefined && labels[key] !== null ? labels[key] : key;
                    },

                    // 'auto' resolved to '0' / '1' from the default locale, for the preview.
                    get nameOrderWesternResolved() {
                        if (this.nameOrderWestern === 'auto') {
                            return this.defaultLocale.indexOf('ja') === 0 ? '0' : '1';
                        }

                        return this.nameOrderWestern;
                    },

                    openPreview: function () {
                        var form = document.createElement('form');
                        form.method = 'POST';
                        form.action = previewUrl;
                        form.target = '_blank';

                        var token = document.querySelector('meta[name="csrf-token"]');
                        var csrf = document.createElement('input');
                        csrf.type = 'hidden';
                        csrf.name = '_token';
                        csrf.value = token ? token.getAttribute('content') : '';
                        form.appendChild(csrf);

                        const settings = {
                            form_heading: this.formHeading,
                            form_description: this.formDescription,
                            lang: this.selectedLocale,
                            name_order_western: this.nameOrderWestern,
                            show_subject: this.showSubject,
                            subject_required: this.subjectRequired,
                            show_address: this.showAddress,
                            postal_code_required: this.postalCodeRequired,
                            address_required: this.addressRequired,
                            show_phone: this.showPhone,
                            phone_required: this.phoneRequired,
                            show_gender: this.showGender,
                            gender_required: this.genderRequired,
                            show_gender_other: this.showGenderOther,
                            show_gender_prefer_not_to_say: this.showGenderPreferNotToSay,
                            email_confirm_paste_disabled: this.emailConfirmPasteDisabled,
                            show_kana: this.showKana,
                            require_kana: this.requireKana,
                            use_single_page: this.useSinglePage,
                            inquiry_url_slug: this.inquiryUrlSlug,
                            privacy_consent_enabled: this.privacyConsentEnabled,
                            privacy_policy_url: this.privacyPolicyUrl,
                            privacy_consent_text: this.privacyConsentText,
                            throttle_enabled: this.throttleEnabled,
                            throttle_max_attempts: this.throttleMaxAttempts,
                            throttle_decay_minutes: this.throttleDecayMinutes,
                            show_confirmation_page: this.showConfirmationPage,
                        };

                        Object.keys(settings).forEach(function (name) {
                            var input = document.createElement('input');
                            input.type = 'hidden';
                            input.name = name;
                            input.value = settings[name] === null || settings[name] === undefined ? '' : settings[name];
                            form.appendChild(input);
                        });

                        document.body.appendChild(form);
                        form.submit();
                        form.remove();
                    },

                    init: function () {
                        this.$dispatch('right-sidebar-active');
                    },
                };

                // Copied key by key rather than with Object.assign, which would
                // turn the getter above into a fixed value.
                Object.keys(initial).forEach(function (key) {
                    data[key] = initial[key];
                });

                return data;
            });
        });
    </script>
@endpush
