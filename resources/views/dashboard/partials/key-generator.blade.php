<div class="row" id="dashboard-key-generator">
    <div class="col-12 grid-margin">
        <section class="card"
                 aria-labelledby="key-generator-title"
                 data-dashboard-section="key-generator"
                 data-permission-key="dashboard.key-generator">
            <div class="card-body">
                <h4 id="key-generator-title" class="card-title">Manual code generator</h4>
                <p class="text-muted">Generate a code that can be used at a booth.</p>

                <form id="key-generator-form" method="POST" action="{{ route('dashboard.key-generator.store') }}">
                    @csrf
                    <div class="row g-3 align-items-end">
                        <div class="col-sm-5 col-lg-4">
                            <label for="print-type" class="form-label">Print type</label>
                            <select id="print-type" name="print_type" class="form-select" @disabled(! $generationTypes)>
                                <option value="" @selected(old('print_count') !== null && blank(old('print_type')))>
                                    Kosong: customer pilih layout di booth
                                </option>
                                @foreach ($generationTypes as $type)
                                    <option value="{{ $type }}" @selected((old('print_count') !== null ? old('print_type') : ($generationTypes[0] ?? '')) === $type)>
                                        {{ $type }}
                                    </option>
                                @endforeach
                            </select>
                            @error('print_type')
                                <small class="text-danger">{{ $message }}</small>
                            @enderror
                            <small id="print-type-error" class="key-generator-field-error text-danger" hidden></small>
                        </div>
                        <div class="col-sm-4 col-lg-3">
                            <label for="print-count" class="form-label">Print count</label>
                            <input id="print-count"
                                   type="number"
                                   name="print_count"
                                   min="1"
                                   max="100"
                                   value="{{ old('print_count', 1) }}"
                                   class="form-control">
                            @error('print_count')
                                <small class="text-danger">{{ $message }}</small>
                            @enderror
                            <small id="print-count-error" class="key-generator-field-error text-danger" hidden></small>
                        </div>
                        <div class="col-sm-3">
                            <button id="key-generator-submit" type="submit" class="btn btn-primary" @disabled(! $generationTypes)>
                                <i class="mdi mdi-ticket-confirmation-outline me-1"></i> Request code
                            </button>
                        </div>
                    </div>
                </form>

                @if (! $generationTypes)
                    <p class="text-danger mt-3 mb-0">No eligible print types are configured.</p>
                @endif

                <div id="key-generator-feedback"
                     class="alert mt-3 mb-0 {{ session('generationError') ? 'alert-danger' : 'alert-success' }}"
                     role="status"
                     aria-live="polite"
                     @if (! session('generationError') && ! session('generatedCode')) hidden @endif>
                    @if (session('generationError'))
                        {{ session('generationError') }}
                    @elseif (session('generatedCode'))
                        <div>Code generated and ready to use at the booth:</div>
                        <strong class="fs-4">{{ implode('-', str_split(session('generatedCode'), 3)) }}</strong>
                        @if (session('generatedEmptyType'))
                            <div class="small mt-1">Print type kosong: customer pilih layout sendiri di booth.</div>
                        @endif
                    @endif
                </div>

                <p class="text-muted small mt-4 mb-2">
                    Print types 101, 103, 104, and 105 are eligible. Type 111 is reserved for ID/visa.
                </p>
                <small class="text-muted">
                    101: standar 2 lembar<br>
                    103: standar 4 foto, bigroom 4 photo<br>
                    104: high angle, yearbook<br>
                    105: standar 6 foto<br>
                    111: id/visa<br>
                    Kosong: tanpa print type, customer pilih layout sendiri di booth
                </small>
            </div>
        </section>
    </div>
</div>

<script>
    (function () {
        const form = document.getElementById('key-generator-form');
        if (!form) return;

        const button = document.getElementById('key-generator-submit');
        const feedback = document.getElementById('key-generator-feedback');

        form.addEventListener('submit', async function (event) {
            event.preventDefault();
            feedback.hidden = true;
            feedback.textContent = '';
            feedback.classList.remove('alert-success', 'alert-danger');
            form.querySelectorAll('.key-generator-field-error').forEach(function (element) {
                element.hidden = true;
                element.textContent = '';
            });

            const originalButtonText = button.textContent;
            button.disabled = true;
            button.textContent = 'Generating...';

            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    body: new FormData(form),
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                });
                const result = await response.json();

                if (!response.ok) {
                    Object.entries(result.errors || {}).forEach(function ([field, messages]) {
                        const fieldError = document.getElementById(field.replace('_', '-') + '-error');
                        if (fieldError) {
                            fieldError.textContent = messages[0];
                            fieldError.hidden = false;
                        }
                    });

                    feedback.classList.add('alert-danger');
                    feedback.textContent = result.message || 'Unable to generate code. Please try again.';
                } else {
                    feedback.classList.add('alert-success');
                    feedback.innerHTML = '<div>Code generated and ready to use at the booth:</div>';
                    const code = document.createElement('strong');
                    code.className = 'fs-4';
                    code.textContent = result.code.match(/.{3}/g).join('-');
                    feedback.appendChild(code);
                    if (result.print_type === null) {
                        const note = document.createElement('div');
                        note.className = 'small mt-1';
                        note.textContent = 'Print type kosong: customer pilih layout sendiri di booth.';
                        feedback.appendChild(note);
                    }
                }

                feedback.hidden = false;
            } catch (error) {
                feedback.classList.add('alert-danger');
                feedback.textContent = 'Unable to generate code. Check your connection and try again.';
                feedback.hidden = false;
            } finally {
                button.disabled = false;
                button.textContent = originalButtonText;
            }
        });
    })();
</script>
