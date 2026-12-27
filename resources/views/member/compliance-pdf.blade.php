<!doctype html><html lang="id"><meta charset="utf-8">
<style>
body{font:10px DejaVu Sans;color:#10263e} h1,h2{color:#00579b}h2{margin-bottom:4px;font-size:13px}
h3{font-size:11px;margin:6px 0 0}p{margin:4px 0;overflow-wrap:anywhere}section{border-top:1px solid #bdcddd;padding:6px 0}
</style>
<h1>Kepatuhan pelatihan</h1>
<p>{{ $rows->count() }} penugasan · {{ now('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</p>
@foreach ($rows as $row)
<section>
<h2>{{ $row['member'] }} · {{ $row['department'] }} — {{ $row['batch'] }} · {{ $row['status'] }}</h2>
<p>Tim saat ini · {{ $row['team'] ?? 'Tanpa tim' }} &nbsp; | &nbsp; Kategori · {{ $row['category'] ?? 'Tanpa kategori' }}</p>
<p>Atasan {{ $row['manager'] }} | SME {{ $row['sme'] }} | Jadwal {{ $row['date'] }} | Tenggat {{ $row['deadline'] ?? '—' }}@if(! empty($row['averageRating'])) | Rata-rata evaluasi {{ $row['averageRating'] }}/5 @endif</p>
<p>Sosialisasi · {{ implode(' / ', $row['attendance']) }}</p>
<p>Post-test · {{ $row['test'] }} · Minimal {{ $row['threshold'] }} · {{ implode(' / ', $row['scores']) }}</p>
@foreach ($row['tasks'] as $task)
<h3>Bulan {{ $task['month'] }} · {{ $task['opens'] }} s.d. {{ $task['due'] }} · {{ $task['status'] }} {{ $task['completed'] }} {{ $task['rating'] ? ' · '.$task['rating'].'/5' : '' }}</h3>
@if($task['observation'])<p>{{ $task['observation'] }}</p>@endif
@endforeach
</section>
@endforeach
</html>
