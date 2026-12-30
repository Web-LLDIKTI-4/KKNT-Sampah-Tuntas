@php($showAksi = Auth::user()->role === 'pt')
<x-table
    :ajax="route('ptdpl.listdataserver')"
    :columns="[
        ['data' => 'DT_RowIndex', 'name' => 'DT_RowIndex', 'className' => 'text-center', 'orderable' => false, 'searchable' => false],
        ['data' => 'nidn', 'name' => 'nidn', 'className' => 'text-center'],
        ['data' => 'nama', 'name' => 'nama'],
        ['data' => 'email', 'name' => 'email'],
        ['data' => 'phone', 'name' => 'phone', 'className' => 'text-center'],
        ['data' => 'nm_lemb', 'name' => 'nm_lemb'],
        ['data' => 'location_program', 'name' => 'location_program'],
        ...($showAksi ? [['data' => 'action', 'name' => 'action', 'className' => 'text-center text-nowrap', 'orderable' => false, 'searchable' => false]] : []),
    ]"
>
    <x-slot:thead>
        <tr>
            <th width="1">No</th>
            <th>NIDN</th>
            <th>Nama</th>
            <th>Email</th>
            <th>Hp</th>
            <th>Perguruan Tinggi</th>
            <th>Lokasi Program KKN</th>
            @if ($showAksi)
            <th>Aksi</th>
            @endif
        </tr>
    </x-slot:thead>
</x-table>
