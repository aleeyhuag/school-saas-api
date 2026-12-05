{{-- Shared CSS for the Tick-style and Comment-style report cards. Dompdf renders a
     subset of CSS: tables only (no flexbox / grid). $accent and $soft are set by the including template. --}}
body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #1a1a1a; }
.header { width: 100%; margin-bottom: 14px; border-bottom: 2px solid {{ $accent }}; padding-bottom: 10px; }
.header td { vertical-align: middle; }
.school-name { font-size: 20px; font-weight: bold; color: {{ $accent }}; }
.school-meta { font-size: 10px; color: #555; }
.logo { max-height: 60px; }
.title { text-align: center; font-size: 14px; font-weight: bold; margin: 8px 0 10px; text-transform: uppercase; letter-spacing: 1px; color: {{ $accent }}; }
.info-table { width: 100%; margin-bottom: 12px; }
.info-table td { padding: 2px 0; font-size: 11px; }
.info-label { color: #555; width: 105px; }
.draft-banner { text-align: center; color: #b45309; background: #fef3c7; padding: 6px; margin-bottom: 10px; font-size: 10px; font-weight: bold; }
table.grid { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
table.grid th, table.grid td { border: 1px solid #ccc; padding: 5px 6px; font-size: 10px; text-align: left; }
table.grid th { background: {{ $soft }}; text-transform: uppercase; font-size: 9px; color: #444; }
table.grid td.num, table.grid th.num { text-align: center; }
.section-title { font-size: 10px; font-weight: bold; text-transform: uppercase; color: {{ $accent }}; margin: 4px 0 4px; letter-spacing: .5px; }
.remark-box { border: 1px solid #ccc; padding: 8px 10px; margin-bottom: 10px; }
.remark-box .label { font-size: 9px; color: #555; text-transform: uppercase; margin-bottom: 3px; }
.remark-box .text { font-size: 11px; line-height: 1.45; }
.dates-table { width: 100%; margin-bottom: 6px; }
.dates-table td { padding: 3px 0; font-size: 11px; }
.key { font-size: 8.5px; color: #666; margin-bottom: 10px; line-height: 1.5; }
.footer { margin-top: 24px; font-size: 9px; color: #777; text-align: center; }
