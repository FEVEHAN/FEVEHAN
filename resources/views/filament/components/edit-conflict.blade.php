{{--
    The two versions of a record somebody else saved meanwhile (admin.html ›
    Otomatik Kaydetme): what was typed here beside what is saved now, field
    by field. Only the fields that differ are listed.
--}}
<table class="w-full text-sm">
    <thead>
        <tr class="text-start">
            <th scope="col" class="p-2 text-start">{{ __('Alan') }}</th>
            <th scope="col" class="p-2 text-start">{{ __('Sizin Sürümünüz') }}</th>
            <th scope="col" class="p-2 text-start">{{ __('Kayıttaki Sürüm') }}</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($rows as $row)
            <tr class="border-t border-gray-200">
                <th scope="row" class="p-2 text-start font-medium">{{ $row['field'] }}</th>
                <td class="p-2">{{ $row['mine'] }}</td>
                <td class="p-2">{{ $row['theirs'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
