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

namespace Plugins\DixlaseInquiry\App\Http\Controllers\Admin;

use App\Facades\SiteSettings;
use App\Helpers\AdminHelper;
use App\Helpers\CaptchaHelper;
use App\Models\AuditLog;
use App\Traits\AdminInterfaceTrait;
use App\Traits\AdminLoggedInTrait;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use Plugins\DixlaseInquiry\App\Enums\InquiryStatus;
use Plugins\DixlaseInquiry\App\Http\Requests\Admin\DixlaseInquiryAdminNotificationRequest;
use Plugins\DixlaseInquiry\App\Http\Requests\Admin\DixlaseInquiryAutoReplyRequest;
use Plugins\DixlaseInquiry\App\Http\Requests\Admin\DixlaseInquiryCompletionRequest;
use Plugins\DixlaseInquiry\App\Http\Requests\Admin\DixlaseInquiryFormBasicPreviewRequest;
use Plugins\DixlaseInquiry\App\Http\Requests\Admin\DixlaseInquiryFormBasicRequest;
use Plugins\DixlaseInquiry\App\Http\Requests\Admin\DixlaseInquiryPrivacyRequest;
use Plugins\DixlaseInquiry\App\Mail\DixlaseInquiryAdminNotification;
use Plugins\DixlaseInquiry\App\Mail\DixlaseInquiryAutoReply;
use Plugins\DixlaseInquiry\App\Models\DixlaseInquiry;
use Plugins\DixlaseInquiry\App\Models\DixlaseInquirySetting;
use Plugins\DixlaseInquiry\App\Traits\InquiryFormDataTrait;

class DixlaseInquiryAdminController extends Controller
{
    use AdminInterfaceTrait;
    use AdminLoggedInTrait;

    // EmitsAdminAuditTrait is pulled in transitively via InquiryFormDataTrait;
    // declaring it directly here would trigger a trait-method collision.
    use InquiryFormDataTrait;

    /**
     * Plugin slug used for permission lookups against PermissionRegistry.
     *
     * PermissionRegistry resolves `plugins/{slug}/config/roles.php` from
     * the directory basename, so this must be the PascalCase directory
     * name (`DixlaseInquiry`), not the kebab-case `slug` from plugin.json.
     */
    private const PLUGIN_SLUG = 'DixlaseInquiry';

    public function __construct()
    {
        $this->initialize();
        $this->initializeAfterLogin();
    }

    /**
     * Abort with 403 unless the current member can view (read) the given
     * inquiry menu. Delegates to AdminHelper so SUPER_ADMIN bypasses,
     * core's `role_permission_overrides` deltas, and the plugin defaults
     * in `config/roles.php` are all honoured in one place.
     */
    private function authorizeView(string $menuKey): void
    {
        if (! AdminHelper::canViewPluginMenu(self::PLUGIN_SLUG, $menuKey)) {
            abort(403, __('http/middleware/check_menu_access.no_access_permission'));
        }
    }

    /**
     * Abort with 403 unless the current member can edit (write) the given
     * inquiry menu.
     */
    private function authorizeEdit(string $menuKey): void
    {
        if (! AdminHelper::canEditPluginMenu(self::PLUGIN_SLUG, $menuKey)) {
            abort(403, __('http/middleware/check_menu_edit.no_edit_permission'));
        }
    }

    /**
     * 問い合わせ一覧
     */
    public function index(Request $request): View
    {
        $this->authorizeView('inquiry.index');

        $search = $request->input('search');
        $statusFilter = $request->input('status', '');

        $perPage = (int) $request->input('per_page', 25);
        $allowedPerPage = [10, 25, 50, 100];
        if (! in_array($perPage, $allowedPerPage)) {
            $perPage = 25;
        }

        $inquiries = DixlaseInquiry::query()
            ->when($search, function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%')
                        ->orWhere('subject', 'like', '%'.$search.'%')
                        ->orWhere('message', 'like', '%'.$search.'%');
                });
            })
            ->when($statusFilter, function ($query, $statusFilter) {
                $query->where('status', $statusFilter);
            })
            ->orderBy('submitted_at', 'desc')
            ->paginate($perPage)
            ->withQueryString();

        $unreadCount = DixlaseInquiry::unread()->count();
        $statuses = InquiryStatus::cases();
        $statusLabels = [];
        foreach ($statuses as $status) {
            $statusLabels[$status->value] = $status->label();
        }

        return view('dixlase-inquiry::admin.inquiry.index', array_merge($this->viewParams, [
            'inquiries' => $inquiries,
            'search' => $search,
            'statusFilter' => $statusFilter,
            'unreadCount' => $unreadCount,
            'statuses' => $statuses,
            'statusLabels' => $statusLabels,
            // destroy() now moves the inquiry to the trash (soft delete)
            // rather than dropping the row, so it is EDITOR-safe: an
            // accidental click can be undone from the trash within the
            // retention window. `canDeleteInquiries` keeps its name so
            // both blades and PermissionRegistry-facing code paths still
            // read left-to-right; the underlying key `inquiry.destroy`
            // reflects the routed name. `canViewTrash` gates the
            // "View Trash" link on the toolbar.
            'canDeleteInquiries' => AdminHelper::canEditPluginMenu(self::PLUGIN_SLUG, 'inquiry.destroy'),
            'canViewTrash' => AdminHelper::canViewPluginMenu(self::PLUGIN_SLUG, 'inquiry.trash.index'),
        ]));
    }

    /**
     * 問い合わせ詳細
     */
    public function show(int $id): View
    {
        $this->authorizeView('inquiry.index');

        $inquiry = DixlaseInquiry::findOrFail($id);

        // 自動既読マーク
        $inquiry->markAsRead();

        // ステータスが「新規」の場合は「対応中」に変更
        if ($inquiry->status === InquiryStatus::New) {
            $inquiry->update(['status' => InquiryStatus::InProgress]);
        }

        $statuses = InquiryStatus::cases();
        $statusLabels = [];
        foreach ($statuses as $status) {
            $statusLabels[$status->value] = $status->label();
        }

        return view('dixlase-inquiry::admin.inquiry.show', array_merge($this->viewParams, [
            'inquiry' => $inquiry,
            'statuses' => $statuses,
            'statusLabels' => $statusLabels,
            // Same guard as index(): destroy() now soft-deletes, so
            // this is EDITOR-visible. See index() for the full note.
            'canDeleteInquiries' => AdminHelper::canEditPluginMenu(self::PLUGIN_SLUG, 'inquiry.destroy'),
            // Retention is a policy decision (same tier as the privacy
            // settings page) rather than part of EDITOR triage work.
            'canUpdateExpiresAt' => AdminHelper::canEditPluginMenu(self::PLUGIN_SLUG, 'inquiry.expires-at.update'),
        ]));
    }

    /**
     * Per-row retention edit from the inquiry detail screen.
     *
     * The privacy settings page policy only applies to new submissions, so
     * rows that pre-date opt-in persistence start with expires_at = NULL
     * (= indefinite). This endpoint lets an operator set a retention value
     * on an individual row — pick a preset ("30 days from today"), set a
     * custom datetime, or clear it back to indefinite.
     *
     * Presets add their day count to "today" rather than to submitted_at,
     * because this edit is a mid-life policy decision, not a correction of
     * the original retention.
     */
    public function updateExpiresAt(Request $request, int $id): RedirectResponse
    {
        $this->authorizeEdit('inquiry.expires-at.update');

        $inquiry = DixlaseInquiry::findOrFail($id);

        $validated = $request->validate([
            'mode' => 'required|in:indefinite,30,90,180,365,custom',
            'custom_date' => 'nullable|date|after:now|required_if:mode,custom',
        ]);

        $expiresAt = match ($validated['mode']) {
            'indefinite' => null,
            'custom' => \Illuminate\Support\Carbon::parse($validated['custom_date']),
            default => now()->addDays((int) $validated['mode']),
        };

        // Capture the previous ISO timestamp before the write so the
        // audit entry records the from/to transition.
        $previousExpiresAt = $inquiry->expires_at?->toIso8601String();

        $inquiry->update(['expires_at' => $expiresAt]);

        $this->emitPluginAudit(
            action: 'inquiry_row_retention_updated',
            target: $inquiry,
            context: [
                'expires_at' => [
                    'from' => $previousExpiresAt,
                    'to' => $expiresAt?->toIso8601String(),
                ],
                'mode' => $validated['mode'],
            ],
        );

        return redirect()->route('dixlase-inquiry::admin.inquiry.show', $id)
            ->with('success', __('dixlase-inquiry::admin/inquiry/show.expires_at_updated'));
    }

    /**
     * 問い合わせ削除（ソフトデリート）
     *
     * The model uses SoftDeletes, so this sets `deleted_at` and the row
     * moves to the trash screen instead of dropping. Restore and
     * permanent-delete live under trash() / restore() / forceDestroy().
     */
    public function destroy(int $id): RedirectResponse
    {
        // Not inquiry.index: authorising against the list key would
        // follow whatever the list is set to. `inquiry.destroy` is the
        // key that carries this action's role in config/admin/roles.php.
        $this->authorizeEdit('inquiry.destroy');

        $inquiry = DixlaseInquiry::findOrFail($id);
        $inquiry->delete();

        return redirect()->route('dixlase-inquiry::admin.inquiry.index')
            ->with('success', __('dixlase-inquiry::admin/inquiry/index.deleted'));
    }

    /**
     * ゴミ箱一覧（ソフトデリート済み）
     *
     * Only rows with a non-null `deleted_at` appear here, sorted by
     * most-recently-trashed first. The retention cleanup (30 days) is
     * registered in config/admin/database-cleanup.php; a permanent
     * delete happens either through that job or through the
     * force-destroy / empty controls on this screen.
     */
    public function trash(Request $request): View
    {
        $this->authorizeView('inquiry.trash.index');

        $search = $request->input('search');

        $perPage = (int) $request->input('per_page', 25);
        $allowedPerPage = [10, 25, 50, 100];
        if (! in_array($perPage, $allowedPerPage)) {
            $perPage = 25;
        }

        $inquiries = DixlaseInquiry::onlyTrashed()
            ->when($search, function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%')
                        ->orWhere('subject', 'like', '%'.$search.'%')
                        ->orWhere('message', 'like', '%'.$search.'%');
                });
            })
            ->orderBy('deleted_at', 'desc')
            ->paginate($perPage)
            ->withQueryString();

        return view('dixlase-inquiry::admin.inquiry.trash', array_merge($this->viewParams, [
            'inquiries' => $inquiries,
            'search' => $search,
            // Permanent delete (per-row and bulk empty) is ADMIN-only
            // because it bypasses the retention window and the row
            // cannot be restored afterwards. Editors see the trash so
            // they can restore, but the destructive controls are
            // hidden rather than left to answer with a 403.
            'canForceDestroyInquiries' => AdminHelper::canEditPluginMenu(self::PLUGIN_SLUG, 'inquiry.trash.force-destroy'),
            'canEmptyTrash' => AdminHelper::canEditPluginMenu(self::PLUGIN_SLUG, 'inquiry.trash.empty'),
        ]));
    }

    /**
     * ゴミ箱から復元
     */
    public function restore(int $id): RedirectResponse
    {
        $this->authorizeEdit('inquiry.trash.restore');

        $inquiry = DixlaseInquiry::onlyTrashed()->findOrFail($id);
        $inquiry->restore();

        $this->emitPluginAudit(
            action: 'inquiry_trash_item_restored',
            target: $inquiry,
            context: ['inquiry_id' => $inquiry->id],
        );

        return redirect()->route('dixlase-inquiry::admin.inquiry.trash.index')
            ->with('success', __('dixlase-inquiry::admin/inquiry/trash.restore_success'));
    }

    /**
     * ゴミ箱内の問い合わせを完全削除
     *
     * ADMIN only. The row and its PII are gone for good; there is no
     * further undo. A privacy-driven deletion request (GDPR etc.) is
     * only satisfied once this path has run — a soft-deleted row still
     * carries the data.
     */
    public function forceDestroy(int $id): RedirectResponse
    {
        $this->authorizeEdit('inquiry.trash.force-destroy');

        $inquiry = DixlaseInquiry::onlyTrashed()->findOrFail($id);
        // Capture the id before forceDelete() detaches the model, so the
        // audit entry survives even though the row is about to vanish.
        $destroyedId = (int) $inquiry->id;
        $inquiry->forceDelete();

        $this->emitPluginAudit(
            action: 'inquiry_trash_item_force_destroyed',
            context: ['inquiry_id' => $destroyedId],
            severity: AuditLog::SEVERITY_WARNING,
        );

        return redirect()->route('dixlase-inquiry::admin.inquiry.trash.index')
            ->with('success', __('dixlase-inquiry::admin/inquiry/trash.force_destroy_success'));
    }

    /**
     * ゴミ箱を空にする（一括完全削除）
     *
     * ADMIN only. Iterates per-model rather than issuing a bulk DELETE
     * so any `forceDeleted` model hooks (added later for e.g. attachment
     * cleanup) still fire.
     */
    public function emptyTrash(): RedirectResponse
    {
        $this->authorizeEdit('inquiry.trash.empty');

        $count = 0;
        DixlaseInquiry::onlyTrashed()->each(function ($inquiry) use (&$count) {
            $inquiry->forceDelete();
            $count++;
        });

        $this->emitPluginAudit(
            action: 'inquiry_trash_emptied',
            context: ['deleted_count' => $count],
            severity: AuditLog::SEVERITY_WARNING,
        );

        return redirect()->route('dixlase-inquiry::admin.inquiry.trash.index')
            ->with('success', __('dixlase-inquiry::admin/inquiry/trash.empty_trash_success', ['count' => $count]));
    }

    /**
     * ステータス変更
     */
    public function updateStatus(Request $request, int $id): RedirectResponse
    {
        $this->authorizeEdit('inquiry.status.update');

        $inquiry = DixlaseInquiry::findOrFail($id);

        $request->validate([
            'status' => ['required', 'string', 'in:'.implode(',', array_column(InquiryStatus::cases(), 'value'))],
        ]);

        $inquiry->update(['status' => $request->input('status')]);

        return redirect()->route('dixlase-inquiry::admin.inquiry.show', $id)
            ->with('success', __('dixlase-inquiry::admin/inquiry/show.status_updated'));
    }

    /**
     * 一括ステータス更新
     */
    public function bulkUpdateStatus(Request $request): RedirectResponse
    {
        $this->authorizeEdit('inquiry.bulk-status');

        $validated = $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'integer|exists:'.(new DixlaseInquiry())->getTable().',id',
            'status' => 'required|string|in:'.implode(',', array_column(InquiryStatus::cases(), 'value')),
        ]);

        DixlaseInquiry::whereIn('id', $validated['ids'])
            ->update(['status' => $validated['status']]);

        return redirect()->back()
            ->with('success', __('dixlase-inquiry::admin/inquiry/index.bulk_status_updated', ['count' => count($validated['ids'])]));
    }

    /**
     * 問い合わせ受付状態のトグル（AJAX）
     */
    public function toggleAccepting(Request $request): \Illuminate\Http\JsonResponse
    {
        // Closing the public form is ADMIN-only; see destroy() above for
        // why the list key is the wrong thing to authorise against.
        $this->authorizeEdit('inquiry.toggle-accepting');

        $current = filter_var(DixlaseInquirySetting::get('accepting_inquiries', true), FILTER_VALIDATE_BOOLEAN);
        $newValue = ! $current;
        DixlaseInquirySetting::set('accepting_inquiries', $newValue ? '1' : '0');

        return response()->json([
            'success' => true,
            'accepting' => $newValue,
        ]);
    }

    /**
     * 設定 - 概要ページ
     */
    public function settingsIndex(): View
    {
        $this->authorizeView('inquiry.settings.index');

        $settings = DixlaseInquirySetting::getSettings();

        $captchaEnabled = CaptchaHelper::shouldShowCaptcha(self::CAPTCHA_FORM_KEY);

        return view('dixlase-inquiry::admin.inquiry.settings.index', array_merge($this->viewParams, [
            'settings' => $settings,
            'captchaEnabled' => $captchaEnabled,
        ]));
    }

    /**
     * 設定 - フォーム設定（基本+表示+言語統合）
     */
    public function settingsFormBasic(): View
    {
        $this->authorizeView('inquiry.settings.form-basic');

        $settings = DixlaseInquirySetting::getSettings();

        // 全ロケールのフロント翻訳をJSに渡す
        $locales = \Plugins\DixlaseInquiry\App\Support\InquiryLocaleSupport::enabledLocales();
        $formTranslations = [];
        foreach ($locales as $locale) {
            $formTranslations[$locale] = array_merge(
                trans('dixlase-inquiry::front.form', [], $locale),
                ['confirm_button' => trans('dixlase-inquiry::front.buttons.confirm', [], $locale)],
            );
        }

        // Determine admin mode (Simple=0, Advanced=1)
        $isSimpleMode = (int) SiteSettings::get('admin_mode', 0) === 0;

        return view('dixlase-inquiry::admin.inquiry.settings.form-basic', array_merge($this->viewParams, [
            'settings' => $settings,
            'locales' => $locales,
            'formTranslations' => $formTranslations,
            'isSimpleMode' => $isSimpleMode,
            'formBasicInitial' => $this->formBasicInitial($settings, $isSimpleMode, $formTranslations),
            'formBasicPreviewUrl' => route('dixlase-inquiry::admin.inquiry.settings.form-basic.preview.store'),
        ]));
    }

    /**
     * Initial values of the form settings screen, read by the
     * inquiryFormBasicSettings Alpine component (#127, #131). Old input wins
     * after a validation error; Simple mode pins the fields it hides.
     *
     * @param  array<string, array<string, mixed>>  $formTranslations
     * @return array<string, mixed>
     */
    private function formBasicInitial(object $settings, bool $isSimpleMode, array $formTranslations): array
    {
        $nameOrder = old('name_order_western', $settings->name_order_western ?? '0');
        $nameOrder = $nameOrder === 'auto' ? 'auto' : (filter_var($nameOrder, FILTER_VALIDATE_BOOLEAN) ? '1' : '0');

        return [
            'isSimpleMode' => $isSimpleMode,
            'formHeading' => (string) old('form_heading', $settings->form_heading ?? ''),
            'formDescription' => (string) old('form_description', $settings->form_description ?? ''),
            'selectedLocale' => $isSimpleMode ? 'auto' : (string) old('lang', $settings->lang ?? 'auto'),
            'useSinglePage' => $isSimpleMode ? '1' : (old('use_single_page', $settings->use_single_page ?? true) ? '1' : '0'),
            'inquiryUrlSlug' => (string) old('inquiry_url_slug', $settings->inquiry_url_slug ?? 'inquiry'),
            'nameOrderWestern' => $isSimpleMode ? '0' : $nameOrder,
            'showSubject' => old('show_subject', $settings->show_subject ?? false) ? '1' : '0',
            'subjectRequired' => old('subject_required', $settings->subject_required ?? false) ? '1' : '0',
            'showAddress' => old('show_address', $settings->show_address ?? false) ? '1' : '0',
            'postalCodeRequired' => old('postal_code_required', $settings->postal_code_required ?? false) ? '1' : '0',
            'addressRequired' => old('address_required', $settings->address_required ?? false) ? '1' : '0',
            'showPhone' => old('show_phone', $settings->show_phone ?? true) ? '1' : '0',
            'phoneRequired' => old('phone_required', $settings->phone_required ?? false) ? '1' : '0',
            'showGender' => old('show_gender', $settings->show_gender ?? false) ? '1' : '0',
            'genderRequired' => old('gender_required', $settings->gender_required ?? false) ? '1' : '0',
            'showGenderOther' => old('show_gender_other', $settings->show_gender_other ?? false) ? '1' : '0',
            'showGenderPreferNotToSay' => old('show_gender_prefer_not_to_say', $settings->show_gender_prefer_not_to_say ?? false) ? '1' : '0',
            'emailConfirmPasteDisabled' => $isSimpleMode ? '1' : (old('email_confirm_paste_disabled', $settings->email_confirm_paste_disabled ?? true) ? '1' : '0'),
            'showKana' => old('show_kana', $settings->show_kana ?? false) ? '1' : '0',
            'requireKana' => old('require_kana', $settings->require_kana ?? false) ? '1' : '0',
            'privacyConsentEnabled' => old('privacy_consent_enabled', $settings->privacy_consent_enabled ?? false) ? '1' : '0',
            'privacyPolicyUrl' => (string) old('privacy_policy_url', $settings->privacy_policy_url ?? ''),
            'privacyConsentText' => (string) old('privacy_consent_text', $settings->privacy_consent_text ?? ''),
            'throttleEnabled' => $isSimpleMode ? '1' : (old('throttle_enabled', $settings->throttle_enabled ?? true) ? '1' : '0'),
            'throttleMaxAttempts' => $isSimpleMode ? '3' : (string) old('throttle_max_attempts', $settings->throttle_max_attempts ?? 3),
            'throttleDecayMinutes' => $isSimpleMode ? '5' : (string) old('throttle_decay_minutes', $settings->throttle_decay_minutes ?? 5),
            'showConfirmationPage' => $isSimpleMode ? '1' : (old('show_confirmation_page', $settings->show_confirmation_page ?? true) ? '1' : '0'),
            'labels' => $formTranslations,
            'defaultLocale' => \Plugins\DixlaseInquiry\App\Support\InquiryLocaleSupport::resolvedDefaultLocale(),
        ];
    }

    /**
     * 設定 - フォーム設定の更新
     */
    public function updateFormBasic(DixlaseInquiryFormBasicRequest $request): RedirectResponse
    {
        $this->authorizeEdit('inquiry.settings.form-basic');

        DixlaseInquirySetting::updateSettings($request->validated());

        return redirect()->route('dixlase-inquiry::admin.inquiry.settings.form-basic')
            ->with('success', __('dixlase-inquiry::admin/inquiry/settings/form-basic.settings_updated'));
    }

    /**
     * 設定 - 完了ページ設定
     */
    public function settingsCompletion(): View
    {
        $this->authorizeView('inquiry.settings.completion');

        $settings = DixlaseInquirySetting::getSettings();

        return view('dixlase-inquiry::admin.inquiry.settings.completion', array_merge($this->viewParams, [
            'settings' => $settings,
        ]));
    }

    /**
     * 設定 - 完了ページ設定の更新
     */
    public function updateCompletion(DixlaseInquiryCompletionRequest $request): RedirectResponse
    {
        $this->authorizeEdit('inquiry.settings.completion');

        DixlaseInquirySetting::updateSettings($request->validated());

        return redirect()->route('dixlase-inquiry::admin.inquiry.settings.completion')
            ->with('success', __('dixlase-inquiry::admin/inquiry/settings/completion.settings_updated'));
    }

    /**
     * 設定 - 管理者通知設定
     */
    public function settingsAdminNotification(): View
    {
        $this->authorizeView('inquiry.settings.admin-notification');

        // Disable the save button for members who may view but not edit this
        // page. Core's <x-admin.save-button> reads the shared `menuEditable`
        // flag (normally set by CheckMenuAccess, which does not run on plugin
        // admin routes), so share it here from the plugin permission.
        \Illuminate\Support\Facades\View::share('menuEditable', AdminHelper::canEditPluginMenu(self::PLUGIN_SLUG, 'inquiry.settings.admin-notification'));

        $settings = DixlaseInquirySetting::getSettings();

        // メールテスト状態を取得
        $sessionTestResults = session('mail_test_results', []);
        $mailConnectionTested = (bool) ($sessionTestResults['mail_connection_tested'] ?? SiteSettings::get('mail_connection_tested', false));
        $mailSendTested = (bool) ($sessionTestResults['mail_send_tested'] ?? SiteSettings::get('mail_send_tested', false));
        $mailReceiveTested = (bool) ($sessionTestResults['mail_receive_tested'] ?? SiteSettings::get('mail_receive_tested', false));

        return view('dixlase-inquiry::admin.inquiry.settings.admin-notification', array_merge($this->viewParams, [
            'settings' => $settings,
            'mailConnectionTested' => $mailConnectionTested,
            'mailSendTested' => $mailSendTested,
            'mailReceiveTested' => $mailReceiveTested,
        ]));
    }

    /**
     * 設定 - 管理者通知設定の更新
     */
    public function updateAdminNotification(DixlaseInquiryAdminNotificationRequest $request): RedirectResponse
    {
        $this->authorizeEdit('inquiry.settings.admin-notification');

        DixlaseInquirySetting::updateSettings($request->validated());

        return redirect()->route('dixlase-inquiry::admin.inquiry.settings.admin-notification')
            ->with('success', __('dixlase-inquiry::admin/inquiry/settings/admin-notification.settings_updated'));
    }

    /**
     * 設定 - プライバシー設定(保存ポリシーと保存期間)
     */
    public function settingsPrivacy(): View
    {
        $this->authorizeView('inquiry.settings.privacy');

        $settings = DixlaseInquirySetting::getSettings();

        // Resolve the stored retention_days into the (mode, custom-value) pair
        // the form widget uses. Preset values collapse to a mode string; any
        // other positive integer renders as "custom" with the value in the
        // custom input. Null (or empty string) means indefinite retention.
        $retentionDays = $settings->retention_days;
        if ($retentionDays === null || $retentionDays === '') {
            $retentionMode = 'indefinite';
            $retentionCustom = '';
        } else {
            $daysInt = (int) $retentionDays;
            if (in_array($daysInt, [30, 90, 180, 365], true)) {
                $retentionMode = (string) $daysInt;
                $retentionCustom = '';
            } else {
                $retentionMode = 'custom';
                $retentionCustom = (string) $daysInt;
            }
        }

        return view('dixlase-inquiry::admin.inquiry.settings.privacy', array_merge($this->viewParams, [
            'settings' => $settings,
            'retentionMode' => $retentionMode,
            'retentionCustom' => $retentionCustom,
        ]));
    }

    /**
     * 設定 - プライバシー設定の更新
     *
     * Writes the two KV rows directly rather than going through
     * DixlaseInquirySetting::updateSettings(), because the form field
     * `retention_mode` is a UI helper that collapses into `retention_days`
     * on the storage side, and the indefinite case persists as NULL.
     * updateSettings() would store the literal 'indefinite' string.
     */
    public function updatePrivacy(DixlaseInquiryPrivacyRequest $request): RedirectResponse
    {
        $this->authorizeEdit('inquiry.settings.privacy');

        $validated = $request->validated();

        $storeInquiries = filter_var($validated['store_inquiries'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $retentionDays = match ($validated['retention_mode']) {
            'indefinite' => null,
            'custom' => (int) ($validated['retention_days_custom'] ?? 90),
            default => (int) $validated['retention_mode'],
        };

        // Snapshot the previous policy values so the audit entry records
        // the from/to transition, not just the resulting state. Reads
        // happen before the writes to catch the actual change set.
        // getSettings() returns a stdClass (see DixlaseInquirySetting).
        $settings = DixlaseInquirySetting::getSettings();
        $previousStoreInquiries = (bool) ($settings->store_inquiries ?? false);
        $previousRetentionDays = $this->normalizeRetentionDays($settings->retention_days ?? null);

        DixlaseInquirySetting::set('store_inquiries', $storeInquiries ? '1' : '0');
        DixlaseInquirySetting::set('retention_days', $retentionDays === null ? null : (string) $retentionDays);

        $this->emitPluginAudit(
            action: 'inquiry_settings_privacy_updated',
            context: [
                'store_inquiries' => ['from' => $previousStoreInquiries, 'to' => $storeInquiries],
                'retention_days' => ['from' => $previousRetentionDays, 'to' => $retentionDays],
            ],
        );

        return redirect()->route('dixlase-inquiry::admin.inquiry.settings.privacy')
            ->with('success', __('dixlase-inquiry::admin/inquiry/settings/privacy.settings_updated'));
    }

    /**
     * 設定 - 自動返信設定
     */
    public function settingsAutoReply(): View
    {
        $this->authorizeView('inquiry.settings.auto-reply');

        $settings = DixlaseInquirySetting::getSettings();

        return view('dixlase-inquiry::admin.inquiry.settings.auto-reply', array_merge($this->viewParams, [
            'settings' => $settings,
        ]));
    }

    /**
     * 設定 - 自動返信設定の更新
     */
    public function updateAutoReply(DixlaseInquiryAutoReplyRequest $request): RedirectResponse
    {
        $this->authorizeEdit('inquiry.settings.auto-reply');

        DixlaseInquirySetting::updateSettings($request->validated());

        return redirect()->route('dixlase-inquiry::admin.inquiry.settings.auto-reply')
            ->with('success', __('dixlase-inquiry::admin/inquiry/settings/auto-reply.settings_updated'));
    }

    /**
     * プレビュー設定をセッションに保存してリダイレクト
     */
    public function storePreviewSettings(DixlaseInquiryFormBasicPreviewRequest $request): RedirectResponse
    {
        $this->authorizeEdit('inquiry.settings.form-basic');

        // Only what this page saves, validated the way saving it is.
        session(['inquiry_preview_settings' => $request->validated()]);

        return redirect()->route('dixlase-inquiry::admin.inquiry.settings.form-basic.preview');
    }

    /**
     * プレビュー用設定を取得
     * セッションのフォーム設定をDB保存済み設定にマージして返す
     */
    private function getPreviewSettings(): object
    {
        $dbSettings = DixlaseInquirySetting::getSettings();
        $previewData = session('inquiry_preview_settings');

        if (! $previewData) {
            return $dbSettings;
        }

        // DB設定をベースにプレビュー設定で上書き
        //
        // The keys this page owns, so the merge states what the preview
        // is about rather than taking whatever the session holds.
        //
        // Instantiated directly rather than resolved from the container:
        // resolving a FormRequest validates it, and nothing is being
        // submitted here.
        $allowedKeys = array_keys((new DixlaseInquiryFormBasicPreviewRequest())->rules());

        $merged = (array) $dbSettings;
        foreach (array_intersect_key($previewData, array_flip($allowedKeys)) as $key => $value) {
            $merged[$key] = $value;
        }

        return (object) $merged;
    }

    /**
     * プレビューページ表示
     */
    public function showPreview(): View
    {
        $this->authorizeView('inquiry.settings.form-basic');

        $settings = $this->getPreviewSettings();

        $this->applyFormLocale($settings);

        $privacyUrl = $this->resolvePrivacyPolicyUrl($settings);

        $formAction = route('dixlase-inquiry::admin.inquiry.settings.form-basic.preview.confirm');
        $sendAction = route('dixlase-inquiry::admin.inquiry.settings.form-basic.preview.send');

        $captchaEnabled = CaptchaHelper::shouldShowCaptcha(self::CAPTCHA_FORM_KEY);
        $captchaWidget = $captchaEnabled ? CaptchaHelper::renderWidget(self::CAPTCHA_FORM_KEY) : null;

        return view('dixlase-inquiry::front.inquiries.preview', [
            'settings' => $settings,
            'privacyUrl' => $privacyUrl,
            'genderOptions' => $this->getGenderOptions($settings),
            'prefectures' => $this->getPrefectures(),
            'formAction' => $settings->show_confirmation_page ?? true
                ? $formAction
                : $sendAction,
            'isPreview' => true,
            'captchaEnabled' => $captchaEnabled,
            'captchaWidget' => $captchaWidget,
        ]);
    }

    /**
     * プレビュー確認画面
     */
    public function previewConfirm(Request $request): View
    {
        $this->authorizeView('inquiry.settings.form-basic');

        $settings = $this->getPreviewSettings();

        $this->applyFormLocale($settings);

        return view('dixlase-inquiry::front.inquiries.confirm', [
            'settings' => $settings,
            'data' => $request->all(),
            'genderOptions' => $this->getGenderOptions($settings),
            'isPreview' => true,
        ]);
    }

    /**
     * プレビュー送信処理
     */
    public function previewSend(Request $request): View
    {
        $this->authorizeEdit('inquiry.settings.form-basic');

        $settings = $this->getPreviewSettings();

        $this->applyFormLocale($settings);

        $validated = $request->except(['_token', '_preview_save_to_db', '_preview_send_email']);
        $inquiryData = $this->prepareInquiryData($validated, $settings);

        $inquiry = null;
        $previewSaveToDb = $request->input('_preview_save_to_db') === '1';
        $previewSendEmail = $request->input('_preview_send_email') === '1';

        // トグルに応じてDB保存
        if ($previewSaveToDb) {
            $inquiry = $this->saveInquiry($inquiryData, $request, $settings);
        }

        // トグルに応じてメール送信
        //
        // Built from the stored settings, so the mail the preview sends
        // is the mail the site sends. The notification settings belong to
        // their own page.
        $mailSettings = DixlaseInquirySetting::getSettings();

        if ($previewSendEmail && ! empty($mailSettings->admin_email)) {
            try {
                Mail::to($mailSettings->admin_email)->send(new DixlaseInquiryAdminNotification($inquiryData, $mailSettings));

                if (($mailSettings->auto_reply_enabled ?? false) && ! empty($validated['email'])) {
                    Mail::to($validated['email'])->send(new DixlaseInquiryAutoReply($inquiryData, $mailSettings));
                }
            } catch (\Exception $e) {
                \Log::error('Inquiry preview mail send failed: '.$e->getMessage());
            }
        }

        return view('dixlase-inquiry::front.inquiries.complete', [
            'settings' => $settings,
            'inquiry' => $inquiry,
            'isPreview' => true,
            'previewSavedToDb' => $previewSaveToDb,
            'previewSentEmail' => $previewSendEmail,
        ]);
    }
}
