{{-- Skills & behaviour, as a plain name / rating list in two columns (Classic and Comment styles). --}}
@if(!empty($traitGroups))
    <div style="font-size: 10px; font-weight: bold; text-transform: uppercase; margin: 4px 0;">Skills &amp; Behaviour</div>
    <table style="width: 100%; margin-bottom: 4px;">
        <tr>
            @foreach($traitGroups as $heading => $items)
                <td style="width: 49%; vertical-align: top;">
                    <table style="width: 100%; border-collapse: collapse;">
                        <tr><th colspan="2" style="border: 1px solid #ccc; background: {{ $softColor ?? '#f0f5f3' }}; padding: 4px 6px; font-size: 9px; text-align: left; text-transform: uppercase; color: #444;">{{ $heading }}</th></tr>
                        @foreach($items as $item)
                            <tr>
                                <td style="border: 1px solid #ccc; padding: 3px 6px; font-size: 10px;">{{ $item['name'] }}</td>
                                <td style="border: 1px solid #ccc; padding: 3px 6px; font-size: 10px; width: 70px; text-align: center;">{{ $item['rating'] !== null ? ($ratingScale[$item['rating']] ?? $item['rating']) : '—' }}</td>
                            </tr>
                        @endforeach
                    </table>
                </td>
                @if(!$loop->last)<td style="width: 2%;"></td>@endif
            @endforeach
        </tr>
    </table>
    <div style="font-size: 8.5px; color: #666; margin-bottom: 12px;">
        Key:
        @foreach($ratingScale as $value => $label){{ $value }} = {{ $label }}@if(!$loop->last) &middot; @endif @endforeach
    </div>
@endif
