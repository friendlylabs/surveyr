{{--
    A key's fields, in the add and edit modals: name, a line about it, abilities, and every form or chosen ones (the
    form picker shows only for chosen, pages/integrations.js). $prefix keeps the two modals' ids apart.
--}}
<x-form.input :id="$prefix.'Name'" name="name" :label="__('Name')" :maxlength="App\Models\Integration::NAME_MAX" required autocomplete="off" :placeholder="__('Reporting warehouse')" data-pc-autofocus />
<x-form.input :id="$prefix.'Description'" name="description" :label="__('Description')" maxlength="300" autocomplete="off" :placeholder="__('What uses it, and who to ask about it')" />
<x-form.checklist :id="$prefix.'Abilities'" name="abilities" :label="__('Abilities')" :options="$abilities" :selected="[App\Support\Api\Abilities::FORMS_READ, App\Support\Api\Abilities::RESPONSES_READ]" />
<div>
    <x-form.select :id="$prefix.'Scope'" name="scope" :label="__('Forms')" :options="['all' => __('Every form'), 'chosen' => __('Chosen forms')]" selected="all" :search="false" data-key-scope />
    <div class="mt-3" data-key-forms hidden>
        <x-form.select :id="$prefix.'Forms'" name="forms" :label="__('Chosen forms')" :options="$formOptions" multiple :placeholder="__('Pick forms')" />
    </div>
</div>
