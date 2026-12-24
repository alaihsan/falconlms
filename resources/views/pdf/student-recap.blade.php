@extends('pdf.layout')
@section('title', 'Rekap Tugas')
@php($date = fn (?string $iso) => $iso === null ? '–' : \Illuminate\Support\Facades\Date::parse($iso)->setTimezone(config('app.timezone'))->locale('id')->translatedFormat('j M Y, H.i'))
@php($num = fn (int|float|null $value) => $value === null ? '–' : str_replace('.', ',', (string) $value))
@section('content')
@foreach ($pages as $page)
<div class="page">
    <div class="school">{{ config('app.name') }}</div>
    <h1>Rekap Tugas Siswa</h1>
    <table class="info">
        <tr>
            <td class="label">Nama</td><td><strong>{{ $page['student']->name }}</strong></td>
            <td class="label">Kelas</td><td>{{ $courseName }}</td>
        </tr>
        <tr>
            <td class="label">Username / NIS</td><td>{{ $page['student']->username }}</td>
            <td class="label">Guru</td><td>{{ $teachers }}</td>
        </tr>
        <tr>
            <td class="label">Dicetak</td><td>{{ $date(now()->toIso8601String()) }}</td>
            <td class="label">Isi</td><td>{{ $filterLabel }}</td>
        </tr>
    </table>
    <table class="totals">
        <tr>
            <td><strong>{{ $page['summary']['total'] }}</strong>Semua tugas</td>
            <td><strong class="good">{{ $page['summary']['done'] }}</strong>Sudah dikerjakan</td>
            <td><strong class="wait">{{ $page['summary']['pending'] }}</strong>Belum dikerjakan</td>
            <td><strong class="bad">{{ $page['summary']['overdue'] }}</strong>Lewat tenggat</td>
            <td><strong>{{ $num($page['summary']['average']) }}</strong>Rata-rata nilai (%)</td>
            @if ($page['attendance'])
                <td><strong>{{ $page['attendance']['present'] }}/{{ $page['attendance']['totalSessions'] }}</strong>Hadir</td>
            @endif
        </tr>
    </table>
    <table class="data">
        <thead>
            <tr>
                <th style="width: 3%">No</th>
                <th style="width: 25%">Nama tugas</th>
                @if ($showCourse)<th style="width: 12%">Kelas</th>@endif
                <th style="width: 14%">Tenggat</th>
                <th style="width: 14%">Status</th>
                <th style="width: 14%">Dikumpulkan</th>
                <th style="width: 7%" class="num">Nilai</th>
                <th>Catatan guru</th>
            </tr>
        </thead>
        <tbody>
        @forelse ($page['rows'] as $row)
            <tr>
                <td>{{ $loop->iteration }}</td>
                <td>{{ $row['title'] }}<br><span class="muted">{{ $row['typeLabel'] }}{{ $row['topic'] ? ' · '.$row['topic'] : '' }}</span></td>
                @if ($showCourse)<td>{{ $row['courseName'] }}</td>@endif
                <td>{{ $row['dueAt'] ? $date($row['dueAt']) : 'Tanpa tenggat' }}</td>
                <td>
                    <span class="{{ $row['done'] ? 'good' : ($row['overdue'] ? 'bad' : 'wait') }}">{{ $row['statusLabel'] }}</span>
                    @if ($row['timing'])<br><span class="muted">{{ $row['timing'] }}</span>@endif
                </td>
                <td>{{ $date($row['doneAt']) }}@if ($row['files'] > 0 && $row['done'])<br><span class="muted">{{ $row['files'] }} berkas</span>@endif @if ($row['attempts'] > 0)<br><span class="muted">{{ $row['attempts'] }}× percobaan</span>@endif</td>
                <td class="num">{{ $num($row['score']).($row['score'] !== null && $row['maxPoints'] ? '/'.$row['maxPoints'] : '') }}</td>
                <td>{{ $row['feedback'] ? \Illuminate\Support\Str::limit($row['feedback'], 300) : '' }}</td>
            </tr>
        @empty
            <tr><td colspan="{{ $showCourse ? 8 : 7 }}" class="muted">Tidak ada tugas.</td></tr>
        @endforelse
        </tbody>
    </table>
    @if ($page['grades'] !== [])
        <h2>Nilai ulangan dan lainnya</h2>
        <table class="data">
            <thead><tr><th style="width: 40%">Nama</th><th style="width: 20%">Jenis</th><th style="width: 15%">Tanggal</th><th style="width: 10%" class="num">Nilai</th><th>Catatan</th></tr></thead>
            <tbody>
            @foreach ($page['grades'] as $grade)
                <tr>
                    <td>{{ $grade['title'] }}</td>
                    <td>{{ $grade['categoryLabel'] }}</td>
                    <td>{{ $grade['date'] ? \Illuminate\Support\Facades\Date::parse($grade['date'])->locale('id')->translatedFormat('j M Y') : '–' }}</td>
                    <td class="num">{{ $num($grade['score']).($grade['score'] !== null ? '/'.$grade['maxPoints'] : '') }}</td>
                    <td>{{ $grade['note'] }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
    @if (! $showCourse)
        <table class="signature">
            <tr><td>Orang tua/wali</td><td>Guru</td></tr>
            <tr><td class="line">(....................................)</td><td class="line">(....................................)</td></tr>
        </table>
    @endif
</div>
@endforeach
@endsection
