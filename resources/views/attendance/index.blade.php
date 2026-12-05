<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Attendance XML Manager</title>
    @vite(['resources/css/app.css','resources/js/app.js'])
</head>
<body>
<header class="app-header py-3 mb-4">
    <div class="container-fluid px-4 d-flex align-items-center justify-content-between">
        <h1>Attendance XML Manager</h1>
        <span class="small text-white-50">Local utility · Asia/Riyadh</span>
    </div>
</header>
<main class="container-fluid px-4 pb-5">
    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('download'))
        <div class="alert alert-success d-flex justify-content-between align-items-center">
            Export ready.
            <a class="btn btn-sm btn-success" href="{{ session('download') }}">Download file</a>
        </div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <div class="row g-3 mb-4">
        @foreach([
            'Uploaded files'=>$summary['files'],'Machine names'=>$summary['machines'],'Attendance records'=>$summary['records'],
            'Invalid records'=>$summary['invalid'],'Matching records'=>$summary['matching']
        ] as $label=>$value)
        <div class="col"><div class="card metric h-100"><div class="card-body py-3"><div class="text-secondary small">{{ $label }}</div><div class="metric-value">{{ number_format($value) }}</div></div></div></div>
        @endforeach
    </div>

    <div class="row g-3">
        <div class="col-xl-5">
            <div class="card mb-3">
                <div class="card-header">Upload XML exports</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('attendance.upload') }}" enctype="multipart/form-data">
                        @csrf
                        <label id="dropzone" class="dropzone w-100 d-flex flex-column align-items-center justify-content-center p-4" for="xml_files">
                            <strong>Drop XML files here</strong>
                            <span class="text-secondary small">or choose multiple .xml files</span>
                            <input class="d-none" id="xml_files" type="file" name="xml_files[]" accept=".xml,text/xml" multiple>
                        </label>
                        <div id="selected_files" class="small text-secondary mt-2"></div>
                        <button class="btn btn-primary mt-3">Upload and analyze</button>
                        <div class="progress mt-3 d-none"><div class="progress-bar" style="width:100%">Processing</div></div>
                    </form>
                </div>
            </div>
            <div class="card">
                <div class="card-header d-flex justify-content-between">Attendance filters
                    <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#quickDates">Quick selections</button>
                </div>
                <div class="card-body">
                    <form method="POST" action="{{ route('attendance.preview') }}">
                        @csrf
                        <select class="form-select mb-3" name="mode" id="mode">
                            <option value="all" @selected($filters['mode']==='all')>All dates</option>
                            <option value="single" @selected($filters['mode']==='single')>Single date</option>
                            <option value="range" @selected($filters['mode']==='range')>Date range</option>
                        </select>
                        <div class="row g-2 mb-2" id="single-date-field">
                            <div class="col"><label class="form-label">Date</label><input class="form-control" type="date" name="date" value="{{ $filters['mode']==='single' ? $filters['start'] : '' }}"></div>
                        </div>
                        <div class="row g-2 mb-2" id="range-date-fields">
                            <div class="col"><label class="form-label">Start date</label><input class="form-control" type="date" name="start" value="{{ $filters['mode']==='range' ? $filters['start'] : '' }}"></div>
                            <div class="col"><label class="form-label">End date</label><input class="form-control" type="date" name="end" value="{{ $filters['mode']==='range' ? $filters['end'] : '' }}"></div>
                        </div>
                        <div class="collapse mb-2" id="quickDates">
                            <button class="btn btn-sm btn-outline-secondary me-1 mb-1" type="button" data-quick="today">Today</button>
                            <button class="btn btn-sm btn-outline-secondary me-1 mb-1" type="button" data-quick="yesterday">Yesterday</button>
                            <button class="btn btn-sm btn-outline-secondary me-1 mb-1" type="button" data-quick="7">Last 7 days</button>
                            <button class="btn btn-sm btn-outline-secondary me-1 mb-1" type="button" data-quick="30">Last 30 days</button>
                            <button class="btn btn-sm btn-outline-secondary me-1 mb-1" type="button" data-quick="current-month">Current month</button>
                            <button class="btn btn-sm btn-outline-secondary me-1 mb-1" type="button" data-quick="previous-month">Previous month</button>
                            <button class="btn btn-sm btn-outline-secondary me-1 mb-1" type="button" data-quick="available" data-dates="{{ implode(',', $availableDates) }}" @disabled($availableDates===[])>Available dates</button>
                        </div>
                        <label class="form-label" for="pins">Employee PINs <span class="text-secondary">(optional, comma-separated)</span></label>
                        <input class="form-control mb-2" id="pins" name="pins" list="available-pins" value="{{ $filters['pins'] }}" placeholder="All employees or e.g. 003936, 3937">
                        <datalist id="available-pins">@foreach($availablePins as $pin)<option value="{{ $pin }}"></option>@endforeach</datalist>
                        <label class="form-label">Machines <span class="text-secondary">(optional)</span></label>
                        <select class="form-select mb-2" name="machines[]" multiple size="3">
                            @foreach($availableMachines as $machine)<option value="{{ $machine }}" @selected(in_array($machine, $filters['machines'] ?? [], true))>{{ $machine }}</option>@endforeach
                        </select>
                        <label class="form-label">Source files <span class="text-secondary">(none selected means all)</span></label>
                        <select class="form-select mb-3" name="sources[]" multiple size="4">
                            @foreach($sources as $source)<option value="{{ $source['id'] }}" @selected(in_array($source['id'], $filters['sources'] ?? [], true))>{{ $source['display_name'] ?? $source['filename'] }}</option>@endforeach
                        </select>
                        <button class="btn btn-primary">Apply filters</button>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-xl-7">
            <div class="card mb-3">
                <div class="card-header">Uploaded file analysis</div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr><th>Filename</th><th>Machine</th><th>Sensor</th><th>Size</th><th>Rows</th><th>Valid / Invalid dates</th><th>Missing attrs</th><th>Earliest</th><th>Latest</th><th>Dates</th><th>Duplicates</th><th>Status</th></tr></thead>
                        <tbody>
                        @forelse($sources as $source)
                            @php $a=$source['analysis'] ?? []; @endphp
                            <tr>
                                <td class="text-break">{{ $source['filename'] }}</td>
                                <td>{{ is_array($a['machines']??null)?implode(', ', $a['machines']):'—' }}</td>
                                <td>{{ is_array($a['sensors']??null)?implode(', ', $a['sensors']):'—' }}</td>
                                <td>{{ number_format($source['size']) }} B</td>
                                <td>{{ $a['total']??'—' }}</td>
                                <td>{{ ($a['valid']??0).' / '.($a['invalid']??0) }}</td>
                                <td>{{ $a['missing_attributes']??0 }}</td>
                                <td>{{ $a['earliest']??'—' }}</td><td>{{ $a['latest']??'—' }}</td>
                                <td>{{ $a['distinct_dates']??'—' }}</td><td>{{ $a['duplicates']??0 }}</td>
                                <td class="status-{{ strtolower($source['status']) }}">{{ $source['status'] }}{{ $source['error']?' — '.e($source['error']):'' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="12" class="text-center text-secondary py-4">No files uploaded.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card mb-3">
                <div class="card-header d-flex justify-content-between align-items-center">Attendance preview
                    <span class="small text-secondary">{{ number_format($summary['matching']) }} matches · {{ number_format($summary['employees']) }} employees · {{ number_format($summary['machines']) }} machines</span>
                    <form method="POST" action="{{ route('attendance.clear') }}">@csrf<button class="btn btn-sm btn-outline-danger">Clear batch</button></form>
                </div>
                <div class="preview-table table-responsive">
                    <table class="table table-sm table-striped mb-0">
                        <thead><tr><th>Source</th><th>Pin</th><th>sTime</th><th>MachineName</th><th>checktype</th><th>sensorid</th><th>sDate</th></tr></thead>
                        <tbody>
                        @foreach($preview as $row)<tr><td>{{ $row['SourceFile'] }}</td><td>{{ $row['Pin'] }}</td><td>{{ $row['sTime'] }}</td><td>{{ $row['MachineName'] }}</td><td>{{ $row['checktype'] }}</td><td>{{ $row['sensorid'] }}</td><td>{{ $row['sDate'] }}</td></tr>@endforeach
                        </tbody>
                    </table>
                </div>
                <div class="card-footer small text-secondary">
                    Sources: {{ implode(', ', $summary['sources']) ?: '—' }}<br>
                    Machines: {{ implode(', ', $summary['machine_names']) ?: '—' }}
                    <span class="float-end">Page {{ $page }} of {{ $pages }}</span>
                    <nav class="mt-2" aria-label="Preview pages">
                        @if($page > 1)<a class="btn btn-sm btn-outline-secondary" href="{{ route('attendance.index', ['page'=>$page-1]) }}">Previous</a>@endif
                        @if($page < $pages)<a class="btn btn-sm btn-outline-secondary" href="{{ route('attendance.index', ['page'=>$page+1]) }}">Next</a>@endif
                    </nav>
                </div>
            </div>
            <div class="card">
                <div class="card-header">Export configuration</div>
                <div class="card-body">
                    <div class="row g-2">
                        <div class="col-md-4">
                            <form method="POST" action="{{ route('export.xml') }}">@csrf
                                @include('attendance.export-filters')
                                <label class="form-check mb-1"><input class="form-check-input" type="checkbox" name="split_pins" value="1"> Separate selected PINs</label>
                                <button class="btn btn-outline-primary w-100">Download XML</button>
                            </form>
                        </div>
                        <div class="col-md-4">
                            <form method="POST" action="{{ route('export.excel') }}">@csrf
                                @include('attendance.export-filters')
                                <label class="form-check mb-1"><input class="form-check-input" type="checkbox" name="combined" value="1"> Combined workbook</label>
                                <label class="form-check mb-1"><input class="form-check-input" type="checkbox" name="split_pins" value="1"> Separate selected PINs</label>
                                <button class="btn btn-outline-primary w-100">Download Excel</button>
                            </form>
                        </div>
                        <div class="col-md-4">
                            <form method="POST" action="{{ route('export.zip') }}">@csrf
                                @include('attendance.export-filters')
                                <select class="form-select mb-1" name="bundle"><option value="both">XML & Excel</option><option value="xml">XML only</option><option value="excel">Excel only</option></select>
                                <label class="form-check mb-1"><input class="form-check-input" type="checkbox" name="generate_empty" value="1" checked> Empty date files</label>
                                <label class="form-check mb-1"><input class="form-check-input" type="checkbox" name="split_pins" value="1"> Separate selected PINs</label>
                                <button class="btn btn-primary w-100">Create ZIP bundle</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>
</body>
</html>
