<p>Your assistance rendered to
        @if($student->gender == "Male")
            him
        @elseif($student->gender == "Female")
            her
        @else
            him/her
        @endif
     will be highly appreciated.<br><br>

    Yours Faithfully<br>
    <img src="{{ public_path("media/signatures/{$setting->authorization_signature}") }}" alt="" style="width: auto; height: 20px;"><br>
    <b>Chimwemwe Mboma</b><br>Director<br>Cell: +265 999 532 688/884 511 827<br>Email: chimwemwemboma@darondrivingschool.com</p>
    <div style="position: absolute; bottom: 15%; right: 0; width: 200px; text-align: center;">
        <img src="data:image/png;base64, {!! $qrCode !!} " style="display: block; width: 120px; height: 120px; margin: 0 auto;">
        @isset($student->student_number)
            @include('pdf_templates.partials.student_number', ['studentNumber' => $student->student_number])
        @endisset
    </div>
    @include('pdf_templates.partials.id')
</div>
</div>
</div>
</body>
</html>
