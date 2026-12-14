{{-- CSS dùng chung cho các trang nghiệp vụ của nhân viên: tiếp nhận đặt phòng (UC07), ghi nhận thanh toán (UC10). Bọc nội dung trong <div class="staff-page">. --}}
<style>
    .staff-page{ font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif; max-width: 960px; margin: 0 auto; padding: 20px; color: #1e293b; }
    .staff-page h1{ font-size: 1.75rem; font-weight: 700; margin: 0 0 4px; color: #0f172a; }
    .staff-page .subtitle{ color: #64748b; margin: 0 0 20px; font-size: .95rem; }
    .staff-page .card{ background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 22px; margin-bottom: 18px; box-shadow: 0 1px 3px rgba(0,0,0,.05); }
    .staff-page .card h2{ font-size: 1.05rem; margin: 0 0 16px; color: #0f172a; }
    .staff-page .grid{ display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; }
    .staff-page label{ display: block; font-size: .85rem; font-weight: 600; color: #475569; margin-bottom: 6px; }
    .staff-page .req{ color: #dc2626; }
    .staff-page .form-control{ width: 100%; padding: 10px 12px; font-size: .95rem; border: 1px solid #cbd5e1; border-radius: 8px; box-sizing: border-box; background: #fff; }
    .staff-page .form-control:focus{ outline: none; border-color: #4f46e5; box-shadow: 0 0 0 3px rgba(79,70,229,.1); }
    .staff-page .form-control.is-invalid{ border-color: #dc2626; }
    .staff-page .field-error{ color: #b91c1c; font-size: .8rem; margin-top: 4px; }
    .staff-page .hint{ color: #64748b; font-size: .8rem; margin-top: 4px; }
    .staff-page .btn{ display: inline-flex; align-items: center; gap: 8px; padding: 10px 18px; border-radius: 8px; border: none; font-weight: 600; font-size: .95rem; cursor: pointer; text-decoration: none; }
    .staff-page .btn-primary{ background: #4f46e5; color: #fff; }
    .staff-page .btn-primary:hover{ background: #4338ca; }
    .staff-page .btn-success{ background: #16a34a; color: #fff; }
    .staff-page .btn-success:hover{ background: #15803d; }
    .staff-page .btn-light{ background: #f1f5f9; color: #334155; }
    .staff-page .actions{ display: flex; gap: 10px; justify-content: flex-end; flex-wrap: wrap; margin-top: 18px; }
    .staff-page .alert{ padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-size: .9rem; line-height: 1.6; }
    .staff-page .alert-error{ background: #fef2f2; border-left: 4px solid #dc2626; color: #991b1b; }
    .staff-page .alert-error ul{ margin: 6px 0 0; padding-left: 18px; }
    .staff-page .alert-info{ background: #eff6ff; border-left: 4px solid #2563eb; color: #1e3a8a; }
    .staff-page .alert-warning{ background: #fffbeb; border-left: 4px solid #d97706; color: #92400e; }
    .staff-page .room-list{ display: grid; gap: 10px; }
    .staff-page .room-option{ display: flex; gap: 12px; align-items: center; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 14px; cursor: pointer; margin: 0; font-weight: 400; color: #334155; }
    .staff-page .room-option:has(input:checked){ border-color: #4f46e5; background: #eef2ff; }
    .staff-page .room-option .name{ font-weight: 700; color: #0f172a; }
    .staff-page .room-option .price{ margin-left: auto; text-align: right; white-space: nowrap; }
    .staff-page .muted{ color: #64748b; font-size: .85rem; }
    .staff-page .check{ display: flex; gap: 8px; align-items: center; font-weight: 600; color: #334155; }
    .staff-page .summary-row{ display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px dashed #e2e8f0; font-size: .95rem; }
    .staff-page .summary-row:last-child{ border-bottom: none; }
    .staff-page .summary-total{ font-size: 1.2rem; font-weight: 800; color: #4f46e5; }
</style>
<style>
    .staff-page .tabs{ display: flex; gap: 6px; border-bottom: 1px solid #e2e8f0; margin-bottom: 18px; }
    .staff-page .tabs a{ padding: 10px 14px; text-decoration: none; color: #64748b; font-weight: 600; border-bottom: 2px solid transparent; margin-bottom: -1px; }
    .staff-page .tabs a.active{ color: #4f46e5; border-color: #4f46e5; }
    .staff-page .alert-success{ background: #f0fdf4; border-left: 4px solid #16a34a; color: #166534; }
    .staff-page table{ width: 100%; border-collapse: collapse; font-size: .9rem; }
    .staff-page th{ background: #1e293b; color: #fff; text-align: left; padding: 11px 12px; font-size: .78rem; text-transform: uppercase; letter-spacing: .04em; white-space: nowrap; }
    .staff-page td{ padding: 11px 12px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
    .staff-page tr.highlight td{ background: #ecfdf5; }
    .staff-page .table-wrap{ overflow-x: auto; background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; }
    .staff-page .badge{ display: inline-block; padding: 4px 10px; border-radius: 999px; font-size: .75rem; font-weight: 700; white-space: nowrap; }
    .staff-page .badge-gray{ background: #f1f5f9; color: #475569; }
    .staff-page .badge-amber{ background: #fef3c7; color: #92400e; }
    .staff-page .badge-blue{ background: #dbeafe; color: #1d4ed8; }
    .staff-page .badge-green{ background: #dcfce7; color: #166534; }
    .staff-page .badge-red{ background: #fee2e2; color: #b91c1c; }
    .staff-page .money{ text-align: right; white-space: nowrap; }
    .staff-page .stats{ display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; }
    .staff-page .stat{ background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 14px; }
    .staff-page .stat span{ display: block; font-size: .8rem; color: #64748b; margin-bottom: 4px; }
    .staff-page .stat strong{ font-size: 1.15rem; color: #0f172a; }
</style>
