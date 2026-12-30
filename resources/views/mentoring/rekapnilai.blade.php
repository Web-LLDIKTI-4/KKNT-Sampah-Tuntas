<div class="col-12 table-responsive">
    <table class="table table-sm table-bordered">
        <thead>
            <tr>
                @foreach ($bulan as $angka => $nama)
                    <th>{{ $nama }} ({{ $angka }})</th>
                @endforeach
                <th>Catatan Hasil Verifikasi</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($groupedData as $month => $records)
                @foreach ($records as $index => $item)
                    <tr>
                        @foreach ($bulan as $angka => $nama)
                            <td class="text-center">{{ $month == $angka ? $item->nilai : '' }}</td>
                        @endforeach
                        <td class="text-wrap text-break">{{ $item->hasil_verifikasi ?? '-' }}</td>
                    </tr>
                @endforeach
            @endforeach
        </tbody>
    </table>
</div>
