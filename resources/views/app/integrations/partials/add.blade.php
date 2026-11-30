{{-- New API key (IntegrationsController@store); pages/integrations.js posts it and shows the key once (partials/key-made) --}}
<x-dialog.offcanvas id="addIntegration" :title="__('New API key')" :subtitle="__('For a system rather than a person; it keeps working when people leave.')" :action="route('integrations.store')" :submit="__('Make key')" data-pc-reset data-key-form>
    @include('app.integrations.partials.fields', ['prefix' => 'addIntegration'])
    <x-form.select id="addIntegrationExpires" name="expires" :label="__('Expires')" :options="$lifetimes" :selected="App\Support\Api\Lifetimes::DEFAULT" :search="false" />
</x-dialog.offcanvas>
