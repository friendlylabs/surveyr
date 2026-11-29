{{--
    The full chart panel of one of the report's forms (Visualize's chart fields over that form's questions; free text,
    files and signatures left out), for a grouped chart or a question with its title and visual set first. The attach
    picker opens it, set to add to its section (reports/index.js sets the action). $form, $panel
--}}
<x-dialog.offcanvas :id="'addChart-'.$form->hash" :title="__('Add chart')" :subtitle="$form->title" action="#" :submit="__('Add chart')"
    data-viz-chart-form data-viz-chart-new data-viz-question-visuals="{{ json_encode($panel['visuals'] ?: (object) []) }}">
    <input type="hidden" name="form" value="{{ $form->hash }}">
    @include('app.responses.visualize.partials.chart-fields', ['prefix' => 'addChart'.$loop->index, 'chartable' => $panel['chartable'], 'groupable' => $panel['groupable']])
</x-dialog.offcanvas>
