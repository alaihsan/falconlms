@extends('pdf.layout')
@section('title', 'Rekap Tugas Kelas')
@php($num = fn (int|float|null $value) => $value === null ? '–' : str_replace('.', ',', (string) $value))
@section('content')
<div class="school">{{ config('app.name') }}</div>
<h1>Rekap Tugas Kelas</h1>
<table class="info">
    <tr>
        <td class="label">Kelas</td><td><strong>{{ $courseName }}</strong></td>
        <td class="label">Guru</td><td>{{ $teachers }}</td>
    </tr>
    <tr>
        <td class="label">Jumlah tugas</td><td>{{ $taskCount }}</td>
        <td class="label">Dicetak</td><td>{{ now()->locale('id')->translatedFormat('j M Y, H.i') }}</td>
    </tr>
</table>
<br>
<table class="data">
    <thead>
        <tr>
            <th style="width: 4%">No</th>
            <th>Nama siswa</th>
            <th style="width: 14%">Username / NIS</th>
            <th class="num" style="width: 10%">Selesai</th>
            <th class="num" style="width: 10%">Belum</th>
            <th class="num" style="width: 10%">Lewat tenggat</th>
            <th class="num" style="width: 10%">Terlambat kumpul</th>
            <th class="num" style="width: 10%">Rata-rata (%)</th>
            @if ($hasAttendance)<th class="num" style="width: 10%">Kehadiran</th>@endif
        </tr>
    </thead>
    <tbody>
    @forelse ($students as $student)
        <tr>
            <td>{{ $loop->iteration }}</td>
            <td>{{ $student['name'] }}</td>
            <td>{{ $student['username'] }}</td>
            <td class="num">{{ $student['done'] }}/{{ $student['total'] }}</td>
            <td class="num">{{ $student['pending'] }}</td>
            <td class="num {{ $student['overdue'] > 0 ? 'bad' : '' }}">{{ $student['overdue'] }}</td>
            <td class="num">{{ $student['late'] }}</td>
            <td class="num">{{ $num($student['average']) }}</td>
            @if ($hasAttendance)<td class="num">{{ $student['attendanceRate'] === null ? '–' : $num($student['attendanceRate']).'%' }}</td>@endif
        </tr>
    @empty
        <tr><td colspan="9" class="muted">Belum ada siswa.</td></tr>
    @endforelse
    </tbody>
</table>
@endsection
