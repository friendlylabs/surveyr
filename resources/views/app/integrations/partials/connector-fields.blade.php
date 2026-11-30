{{--
    A connector's fields, in its add and edit panels: name, every form or chosen ones (the picker shows only for
    chosen, pages/integrations.js), and for a digest how often, when and to whom. $prefix keeps the panels' ids apart.
--}}
<x-form.input :id="$prefix.'Name'" name="name" :label="__('Name')" maxlength="80" required autocomplete="off"
    :placeholder="$type === App\Models\Connector::DIGEST ? __('Daily responses') : __('Responses sheet')" data-pc-autofocus />
<div>
    <x-form.select :id="$prefix.'Scope'" name="scope" :label="__('Forms')" :options="['all' => __('Every form'), 'chosen' => __('Chosen forms')]" selected="all" :search="false" data-key-scope />
    <div class="mt-3" data-key-forms hidden>
        <x-form.select :id="$prefix.'Forms'" name="forms" :label="__('Chosen forms')" :options="$formOptions" multiple :placeholder="__('Pick forms')" />
    </div>
</div>
@if ($type === App\Models\Connector::DIGEST)
    <div class="grid gap-4 sm:grid-cols-2">
        <x-form.select :id="$prefix.'Frequency'" name="frequency" :label="__('How often')" :options="['daily' => __('Every day'), 'weekly' => __('Every week')]" selected="daily" :search="false" data-digest-frequency />
        <x-form.select :id="$prefix.'Hour'" name="hour" :label="__('At')" :options="$hours" selected="8" :search="false" />
    </div>
    <div data-digest-weekday hidden>
        <x-form.select :id="$prefix.'Weekday'" name="weekday" :label="__('On')" :options="$weekdays" selected="1" :search="false" />
    </div>
    <x-form.select :id="$prefix.'Recipients'" name="recipients" :label="__('Send to')" :options="$memberOptions" multiple :placeholder="__('Pick people')"
        :hint="__('Each person sees only the forms they can open, and gets nothing when there\'s nothing new.')" />
@endif
