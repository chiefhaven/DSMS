@extends('layouts.backend')

@section('content')
  <!-- Hero -->
  <div class="bg-body-light">
    <div class="content content-full">
      <div class="d-flex flex-sm-row justify-content-sm-between align-items-sm-center">
        <h1 class="flex-grow-1 fs-3 fw-semibold my-2 my-sm-3">Settings</h1>
        <nav class="flex-shrink-0 my-2 my-sm-0 ms-sm-3" aria-label="breadcrumb"></nav>
      </div>
    </div>
  </div>

  <div class="content content-full">
    @include('components.alert')
    <div class="block block-rounded">
        <ul class="nav nav-tabs nav-tabs-block" role="tablist">
            <li class="nav-item">
            <button class="nav-link active" id="system_tab" data-bs-toggle="tab" data-bs-target="#system" role="tab" aria-controls="system" aria-selected="true">
                System
            </button>
            </li>
        <li class="nav-item">
            <button class="nav-link" id="school_details" data-bs-toggle="tab" data-bs-target="#school-details" role="tab" aria-selected="false">
            School Details
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link" id="search-photos-tab" data-bs-toggle="tab" data-bs-target="#search-photos" role="tab" aria-selected="false">
            Invoice
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link" id="backup-tab" data-bs-toggle="tab" data-bs-target="#backup" role="tab" aria-controls="backup" aria-selected="false">
            Backup
            </button>
        </li>
        </ul>
        <div class="block-content tab-content overflow-hidden">
        <div class="tab-pane fade" id="school-details" role="tabpanel" aria-labelledby="search-classic-tab">
            <div class="fs-3 fw-semibold pt-2 pb-4 mb-4 text-center border-bottom">
            Make changes to school details
            </div>
            <div class="row">
            <form class="mb-5" action="{{ route('settings.update') }}" method="post" enctype="multipart/form-data">
                @method('PUT')
                @csrf
                <fieldset @cannot('edit school settings') disabled @endcannot>
                <div class="form-floating mb-4">
                <input type="text" class="form-control @error('school_name') is-invalid @enderror" id="school_name" name="school_name" value="{{$setting->school_name}}">
                <label class="form-label" for="example-school-name-input-floating">School name</label>
                </div>
                <div class="form-floating mb-4">
                <input type="text" class="form-control @error('slogan') is-invalid @enderror" id="slogan" name="slogan" value="{{$setting->slogan}}">
                <label class="form-label" for="example-slogan-input-floating">Slogan</label>
                </div>
                <div class="form-floating mb-4">
                <textarea class="form-control @error('company_description') is-invalid @enderror" id="company_description" name="company_description" style="height: 200px" value="" placeholder="Description here">{{$setting->company_description}}</textarea>
                <label class="form-label" for="example-textarea-floating">Company description</label>
                </div>
                <div class="form-group mb-4">
                    <label for="example-ltf-password">Logo</label>
                    <input type="file" class="form-control @error('logo') is-invalid @enderror" id="logo" name="logo" placeholder="logo" accept=".jpg,.jpeg,.png">
                    {{$setting->logo}}
                </div>
                <div class="form-group mb-4">
                    <label for="example-ltf-password">Favicon</label>
                    <input type="file" class="form-control @error('favicon') is-invalid @enderror" id="favicon" name="favicon" placeholder="Favicon" accept=".jpg,.jpeg,.png">
                    {{$setting->favicon}}
                </div>
                <div class="mb-4 form-floating">
                <input type="file" name="authorization_signature" id="authorization_signature" class="form-control @error('dir_signature') is-invalid @enderror" accept=".jpg,.jpeg,.png">
                {{$setting->authorization_signature}}
                <label class="form-label" for="signature">Authorization Signature</label>
                </div>
                <div class="form-floating mb-4">
                <select class="form-select @error('district') is-invalid @enderror" id="district" name="district">
                    @foreach ($district as $district)
                    <option value="{{$district->name}}" {{ $district->id == $setting->district_id ? 'selected' : '' }}>{{$district->name}}</option>
                    @endforeach
                </select>
                <label for="district">Distirct</label>
                </div>
                <div class="form-floating mb-4">
                <textarea class="form-control @error('address') is-invalid @enderror" id="address" name="address" style="height: 200px" placeholder="School location">{{$setting->address}}</textarea>
                <label class="form-label" for="example-textarea-floating">Physical Address</label>
                </div>
                <div class="form-floating mb-4">
                <input type="tel" class="form-control @error('postal') is-invalid @enderror" id="postal" name="postal" placeholder="Postal" value="{{$setting->postal}}">
                <label class="form-label" for="example-email-input-floating">Postal Address</label>
                </div>
                <div class="form-floating mb-4">
                <input type="tel" class="form-control @error('phone_1') is-invalid @enderror" id="phone_1" name="phone_1" placeholder="phone_1" value="{{$setting->phone_1}}">
                <label class="form-label" for="example-email-input-floating">Phone number</label>
                </div>
                <div class="form-floating mb-4">
                <input type="tel" class="form-control @error('phone_2') is-invalid @enderror" id="phone_2" name="phone_2" placeholder="+2659999888999" value="{{$setting->phone_2}}">
                <label class="form-label" for="example-email-input-floating">Alt phone number</label>
                </div>
                <div class="form-floating mb-4">
                <input type="email" class="form-control @error('email') is-invalid @enderror" id="email" name="email" placeholder="john.doe@example.com" value="{{$setting->email}}">
                <label class="form-label" for="example-email-input-floating">Email address</label>
                </div>
                <div class="form-group mb-4">
                    <label for="example-ltf-password">Currency</label>
                    <select class="form-select @error('currency') is-invalid @enderror" id="currency" name="currency">
                        <option selected value="1">Malawi Kwacha</option>
                    </select>
                </div>
                <div class="form-group mb-4">
                    <label for="example-ltf-password">Time Zone</label>
                    <select class="form-select @error('time_zone') is-invalid @enderror" id="time_zone" name="time_zone">
                        <option selected value="1">Africal/Blantyre</option>
                    </select>
                </div>
                </fieldset>
                @can('edit school settings')
                    <x-form-actions :cancel-url="route('settings.edit')" />
                @endcan
            </form>
            </div>
        </div>
        @include('settings.partials.invoicesettings')
        @include('settings.partials.system')
        @include('settings.partials.backup')

        </div>
    </div>
  </div>
  <!-- END Hero -->

<script>
    createApp({
        setup() {
            const { onMounted, onUnmounted } = Vue;
            let form;
            let button;

            const updateInvoiceSettings = (event) => {
                event.preventDefault();

                const payload = {
                    terms: form.querySelector('#terms').value,
                    header: form.querySelector('#header').value,
                    footer: form.querySelector('#footer').value,
                    year: form.querySelector('#year').value,
                    prefix: form.querySelector('#prefix').value,
                    due: form.querySelector('#due').value,
                    invoice_logo: document.getElementById('logo')?.value ?? '',
                };

                fetch(@json(route('invoice-settings.update')), {
                    method: 'PUT',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                    },
                    body: JSON.stringify(payload),
                }).then((response) => {
                    if (response.ok) {
                        window.location.reload();
                        return;
                    }

                    return response.json().then((data) => {
                        const errors = data.errors || data.error || {};
                        const messages = Array.isArray(errors) ? errors : Object.values(errors).flat();
                        Swal.fire({
                            icon: 'error',
                            title: 'Unable to save invoice settings',
                            text: messages.length ? messages.join(' ') : 'Please try again.',
                        });
                    });
                }).catch((error) => {
                    console.error('Invoice settings update failed:', error);
                    Swal.fire({
                        icon: 'error',
                        title: 'Unable to save invoice settings',
                        text: 'Please try again.',
                    });
                });
            };

            onMounted(() => {
                form = document.getElementById('invoiceSettings');
                button = form?.querySelector('#invoicesettings-update');
                button?.addEventListener('click', updateInvoiceSettings);
            });

            onUnmounted(() => {
                button?.removeEventListener('click', updateInvoiceSettings);
            });
        }
    }).mount('#invoiceSettings');
</script>

@endsection
