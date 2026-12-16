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
    <div class="block block-rounded">
    <ul class="nav nav-tabs nav-tabs-block" role="tablist">
      <li class="nav-item">
        <button class="nav-link active" id="school_details" data-bs-toggle="tab" data-bs-target="#search-classic" role="tab" aria-controls="search-classic" aria-selected="true">
          School Details
        </button>
      </li>
      <li class="nav-item">
        <button class="nav-link" id="search-photos-tab" data-bs-toggle="tab" data-bs-target="#search-photos" role="tab" aria-controls="search-photos" aria-selected="false">
          Invoice
        </button>
      </li>
      <li class="nav-item">
        <button class="nav-link" id="search-customers-tab" data-bs-toggle="tab" data-bs-target="#search-customers" role="tab" aria-controls="search-customers" aria-selected="false">
          System
        </button>
      </li>
      <li class="nav-item">
        <button class="nav-link" id="search-projects-tab" data-bs-toggle="tab" data-bs-target="#search-projects" role="tab" aria-controls="search-projects" aria-selected="false">
          Backup
        </button>
      </li>
    </ul>
    <div class="block-content tab-content overflow-hidden">
      <div class="tab-pane fade active show" id="search-classic" role="tabpanel" aria-labelledby="search-classic-tab">
        <div class="fs-3 fw-semibold pt-2 pb-4 mb-4 text-center border-bottom">
          Make changes to school details
        </div>
        <div class="row">
          <form class="mb-5" action="/settings-update" method="post" enctype="multipart/form-data">
            @csrf
            <div class="form-floating mb-4">
              <input type="text" class="form-control" id="school_name" name="school_name">
              <label class="form-label" for="example-school-name-input-floating">School name</label>
            </div>
            <div class="form-floating mb-4">
              <input type="text" class="form-control" id="slogan" name="slogan">
              <label class="form-label" for="example-slogan-input-floating">Slogan</label>
            </div>
            <div class="form-floating mb-4">
              <textarea class="form-control" id="company_description" name="company_description" style="height: 200px" value="" placeholder="Description here"></textarea>
              <label class="form-label" for="example-textarea-floating">Company description</label>
            </div>
            <div class="form-group mb-4">
                <label for="example-ltf-password">Logo</label>
                <input type="file" class="form-control @error('logo') is-invalid @enderror" id="logo" name="logo" placeholder="logo" accept=".jpg,.jpeg,.png">
            </div>
            <div class="form-group mb-4">
                <label for="example-ltf-password">Favicon</label>
                <input type="file" class="form-control @error('favicon') is-invalid @enderror" id="favicon" name="favicon" placeholder="Favicon" accept=".jpg,.jpeg,.png">
            </div>
            <div class="mb-4 form-floating">
              <input type="file" name="authorization_signature" id="authorization_signature" class="form-control @error('dir_signature') is-invalid @enderror" accept=".jpg,.jpeg,.png">
              <label class="form-label" for="signature">Authorization Signature</label>
            </div>
            <div class="form-floating mb-4">
              <select class="form-select" id="district" name="district">
                @foreach ($district as $district)
                   <option value="{{$district->name}}" {{ $district->id == $setting->district_id ? 'selected' : '' }}>{{$district->name}}</option>
                @endforeach
              </select>
              <label for="district">Distirct</label>
            </div>
            <div class="form-floating mb-4">
              <textarea class="form-control" id="address" name="address" style="height: 200px" placeholder="School location"></textarea>
              <label class="form-label" for="example-textarea-floating">Physical Address</label>
            </div>
            <div class="form-floating mb-4">
              <input type="tel" class="form-control" id="postal" name="postal" placeholder="Postal">
              <label class="form-label" for="example-email-input-floating">Postal Address</label>
            </div>
            <div class="form-floating mb-4">
              <input type="tel" class="form-control" id="phone_1" name="phone_1" placeholder="phone_1">
              <label class="form-label" for="example-email-input-floating">Phone number</label>
            </div>
            <div class="form-floating mb-4">
              <input type="tel" class="form-control" id="phone_2" name="phone_2" placeholder="Phone number">
              <label class="form-label" for="example-email-input-floating">Alt phone number</label>
            </div>
            <div class="form-floating mb-4">
              <input type="email" class="form-control" id="email" name="email" placeholder="john.doe@example.com">
              <label class="form-label" for="example-email-input-floating">Email address</label>
            </div>
            <div class="form-group mb-4">
                <label for="example-ltf-password">Currency</label>
                <select class="form-select" id="currency" name="currency">
                    <option selected value="1">Malawi Kwacha</option>
                  </select>
            </div>
            <div class="form-group mb-4">
                <label for="example-ltf-password">Time Zone</label>
                <select class="form-select" id="time_zone" name="time_zone">
                    <option selected value="1">Africal/Blantyre</option>
                </select>
            </div>
            <x-form-actions :cancel-url="route('settings.edit')" />
          </form>
        </div>
      </div>
      <div class="tab-pane fade" id="search-photos" role="tabpanel" aria-labelledby="search-photos-tab">
        <div class="row">
          <div id="invoice-settings-app">
          <form class="mb-5" id="invoiceSettings" @submit.prevent="updateInvoiceSettings">
            <div class="row g-sm push">
              <div class="container">
                <div class="form-floating mb-4">
                    <textarea class="form-control" id="header" name="header" v-model="header" style="height: 200px" placeholder="Description here"></textarea>
                    <label class="form-label" for="example-textarea-floating">Header text</label>
                </div>
                <div class="form-group mb-4">
                    <label for="example-ltf-password">Logo</label>
                    <input type="file" class="form-control" id="invoice_logo" name="invoice_logo" placeholder="logo">
                </div>
                <div class="form-floating mb-4">
                    <input type="text" class="form-control" id="due" name="due" v-model="due" placeholder="due">
                    <label class="form-label" for="example-email-input-floating">Default invoice due (days)</label>
                </div>
                <div class="form-floating mb-4">
                    <input type="text" class="form-control" id="prefix" name="prefix" v-model="prefix" placeholder="prefix">
                    <label class="form-label" for="example-email-input-floating">Invoice number prefix</label>
                </div>
              </div>
              <div class="mb-4">
                <div class="form-check">
                  <label class="form-check-label" for="block-form8-remember-me">User year in invoice numbering</label>
                  <input class="form-check-input" type="checkbox" value="" id="year" name="year" checked>
                </div>
              </div>
              <div class="form-floating mb-4">
                  <textarea class="form-control" id="terms" name="terms" v-model="terms" style="height: 200px" placeholder="Description here"></textarea>
                  <label class="form-label" for="example-textarea-floating">Invoice terms</label>
              </div>
              <div class="form-floating mb-4">
                  <textarea class="form-control" id="footer" name="footer" v-model="footer" style="height: 200px" placeholder="Description here"></textarea>
                  <label class="form-label" for="example-textarea-floating">Footer text</label>
              </div>
            </div>
            <x-form-actions :cancel-url="route('settings.edit')">
                <button type="submit" class="btn btn-primary rounded-pill px-4" id="invoicesettings-update">Save</button>
            </x-form-actions>
          </form>
          </div>
        </div>
      </div>
      <div class="tab-pane fade" id="search-customers" role="tabpanel" aria-labelledby="search-customers-tab">
        <div class="fs-3 fw-semibold pt-2 pb-4 mb-4 text-center border-bottom">
          Coming soon
        </div>
        <p>Email, SMS gateway settings.</p>
      </div>
    </div>
  </div>
  </div>
  <!-- END Hero -->

  <script>
    createApp({
      setup() {
        const terms = ref('');
        const header = ref('');
        const footer = ref('');
        const prefix = ref('');
        const due = ref('');

        const updateInvoiceSettings = async () => {
          const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
          const logo = document.getElementById('logo')?.value ?? '';

          try {
            const response = await axios.post(
              @json(url('/invoicesettings-update')),
              {
                terms: terms.value,
                header: header.value,
                footer: footer.value,
                year: '',
                prefix: prefix.value,
                due: due.value,
                invoice_logo: logo,
              },
              {
                headers: {
                  'X-CSRF-TOKEN': csrfToken,
                  'X-Requested-With': 'XMLHttpRequest',
                },
              }
            );

            if (response.data) {
              window.location.reload();
            }
          } catch (error) {
            await Swal.fire({
              icon: 'error',
              title: 'Unable to save invoice settings',
              text: error.response?.data?.message || 'Please try again.',
            });
          }
        };

        return {
          terms,
          header,
          footer,
          prefix,
          due,
          updateInvoiceSettings,
        };
      },
    }).mount('#invoice-settings-app');
  </script>

@endsection
