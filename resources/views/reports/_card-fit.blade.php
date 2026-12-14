{{-- One-page fit. Included LAST inside every report card's <style>, so these rules
     win. $density ('normal' | 'compact' | 'tight') is worked out in
     ReportTraitService::densityFor() from how much is on the card. Always sets
     an explicit page margin so every card has the same, known printable area. --}}
@php $density = $density ?? 'normal'; @endphp
.fail { color: #B91C1C; font-weight: bold; }
@if($density === 'normal')
    @page { margin: 26px 30px; }
@elseif($density === 'compact')
    @page { margin: 20px 26px; }
    body { font-size: 10px; }
    .header { margin-bottom: 8px; padding-bottom: 6px; }
    .school-name { font-size: 17px; }
    .school-meta { font-size: 9px; }
    .logo { max-height: 44px; }
    .title { font-size: 12px; margin: 5px 0 6px; }
    .info-table { margin-bottom: 8px; }
    .info-table td { font-size: 10px; padding: 1px 0; }
    table.scores, table.grid { margin-bottom: 7px; }
    table.scores th, table.scores td, table.grid th, table.grid td { padding: 2.5px 4px; font-size: 9px; }
    table.scores th, table.grid th { font-size: 8px; }
    .summary-table { margin-top: 2px; margin-bottom: 7px; }
    .summary-box, .attendance-box { padding: 4px 8px; margin-bottom: 7px; }
    .summary-box .value, .attendance-box .value { font-size: 13px; }
    .summary-box .label, .attendance-box .label { font-size: 8px; }
    .draft-banner { padding: 3px; margin-bottom: 6px; font-size: 9px; }
    .remark-box { padding: 5px 8px; margin-bottom: 6px; }
    .remark-box .text { font-size: 10px; line-height: 1.3; }
    .dates-table td { font-size: 10px; padding: 1px 0; }
    .key { font-size: 8px; margin-bottom: 6px; line-height: 1.35; }
    .section-title { margin: 2px 0 3px; }
    .sign-table { margin-top: 14px; }
    .footer { margin-top: 10px; }
@else
    @page { margin: 16px 22px; }
    body { font-size: 9px; }
    .header { margin-bottom: 5px; padding-bottom: 4px; }
    .school-name { font-size: 15px; }
    .school-meta { font-size: 8px; }
    .logo { max-height: 34px; }
    .title { font-size: 10.5px; margin: 3px 0 4px; letter-spacing: .5px; }
    .info-table { margin-bottom: 5px; }
    .info-table td { font-size: 9px; padding: 0; }
    table.scores, table.grid { margin-bottom: 4px; }
    table.scores th, table.scores td, table.grid th, table.grid td { padding: 1.5px 3px; font-size: 8px; }
    table.scores th, table.grid th { font-size: 7px; }
    .summary-table { margin-top: 0; margin-bottom: 4px; }
    .summary-box, .attendance-box { padding: 2px 6px; margin-bottom: 4px; }
    .summary-box .value, .attendance-box .value { font-size: 11px; }
    .summary-box .label, .attendance-box .label { font-size: 7px; }
    .draft-banner { padding: 2px; margin-bottom: 4px; font-size: 8px; }
    .remark-box { padding: 3px 6px; margin-bottom: 4px; }
    .remark-box .label { font-size: 7px; margin-bottom: 1px; }
    .remark-box .text { font-size: 9px; line-height: 1.2; }
    .dates-table { margin-bottom: 2px; }
    .dates-table td { font-size: 9px; padding: 0; }
    .key { font-size: 7px; margin-bottom: 3px; line-height: 1.25; }
    .section-title { font-size: 8.5px; margin: 1px 0 2px; }
    .sign-table { margin-top: 8px; }
    .sign-table td { font-size: 8px; }
    .footer { margin-top: 5px; font-size: 7.5px; }
@endif
