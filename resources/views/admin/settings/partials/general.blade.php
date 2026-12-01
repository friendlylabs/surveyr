{{-- General (Admin\SettingsController@updateGeneral): the install's name (AppName) and how long the audit log is kept (AuditLog::keepDays) --}}
<form method="POST" action="{{ route('admin.settings.general') }}" onsubmit="submitForm(event)" novalidate class="pc-settings-panel" aria-labelledby="generalSettingsTitle">
    <header class="pc-settings-head">
        <h2 id="generalSettingsTitle" class="pc-section-title">{{ __('General') }}</h2>
        <p class="pc-section-desc">{{ __('Options that apply across the whole install.') }}</p>
    </header>
    <div class="pc-settings-body">
        <div class="flex max-w-160 flex-col gap-5">
            <x-form.input id="appName" name="app_name" :label="__('Name')" :value="$appName ?? ''" :maxlength="App\Support\AppName::MAX" autocomplete="off"
                :placeholder="$appNameDefault" :hint="__('Shown in the menu, page titles and emails. Leave it empty for :name.', ['name' => $appNameDefault])" />
            <x-form.select id="auditKeep" name="audit_keep" :label="__('Keep the audit log for')" :options="$auditRetentions" :selected="$auditKeep" :search="false"
                :hint="__('Sign-ins, settings and changes to forms, responses and zones, with who made them. Older entries are removed every hour.')" />
        </div>
    </div>
    <footer class="pc-settings-foot">
        <button type="submit" class="pc-btn pc-btn-primary" @disabled(config('surveyr.demo'))>{{ __('Save') }}</button>
    </footer>
</form>
