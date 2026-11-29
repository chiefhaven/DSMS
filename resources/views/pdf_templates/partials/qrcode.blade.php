<div style="position: absolute; bottom: 0; right: 0; width: 200px; text-align: center;">
    <img src="data:image/png;base64, {!! $qrCode !!} " style="display: block; width: 120px; height: 120px; margin: 0 auto;">
    @isset($qrStudent->student_number)
        @include('pdf_templates.partials.student_number', ['studentNumber' => $qrStudent->student_number])
    @endisset
</div>
