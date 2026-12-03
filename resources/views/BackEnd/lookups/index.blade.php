@extends('BackEnd.layouts.master')

@section('content')
{{-- Swapped in place after an add, edit or delete, and on a tab change (no full reload) --}}
<div id="lookup_view" data-type="{{ $type }}" data-singular="{{ \Illuminate\Support\Str::singular($label) }}">
<div class="card dt-modern-card border-0 shadow-sm" style="border-radius: 12px; overflow: hidden;">
    <div class="card-header bg-white pt-4 pb-0 px-4" style="border-bottom: 1px solid #f1f5f9;">
        <div class="d-flex align-items-center justify-content-between mb-3">
            <h5 class="m-0 fw-bold text-dark" style="font-size: 1.05rem;"><i class="fas fa-list-alt text-muted me-2"></i>Procurement Lookups</h5>
            <button id="btn_add" class="btn btn-sm px-3 text-white fw-medium shadow-sm" style="background-color: #10b981; border-radius: 6px;">
                <i class="fas fa-plus me-1"></i>Add {{ \Illuminate\Support\Str::singular($label) }}
            </button>
        </div>
        <ul class="nav nav-tabs border-0">
            @foreach ($types as $key => $typeLabel)
                <li class="nav-item">
                    <a class="nav-link lookup-tab {{ $key === $type ? 'active fw-semibold' : 'text-muted' }}" href="{{ route('core.lookups.index', ['type' => $key]) }}">{{ $typeLabel }}</a>
                </li>
            @endforeach
        </ul>
    </div>
    <div class="card-body p-0">
        <table class="table table-sm table-hover align-middle small mb-0">
            <thead class="table-light"><tr>@if ($type === 'expense-classes')<th class="ps-4 text-center" title="Column order on the Details of MOOE (Form B)">Order</th>@endif<th class="{{ $type === 'expense-classes' ? '' : 'ps-4' }}">Code</th><th>Name</th>@if ($hasFund)<th>{{ $type === 'departments' ? 'Budget' : 'APP' }}</th><th>Used by</th>@endif @if ($type === 'item-categories')<th>Expense class (MOOE)</th><th>Procured by</th>@endif<th class="text-center">Status</th><th class="text-center">Used by</th><th class="pe-4"></th></tr></thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr class="{{ $row->is_active ? '' : 'text-muted' }}">
                        @if ($type === 'expense-classes')<td class="ps-4 text-center text-muted">{{ $row->sort_order }}</td>@endif
                        <td class="{{ $type === 'expense-classes' ? '' : 'ps-4' }} fw-semibold">{{ $row->code }}</td>
                        <td>{{ $row->name }}</td>
                        @if ($hasFund)
                            <td><span class="badge {{ $row->fund_group === \App\Enums\FundGroup::Sida ? 'bg-warning text-dark' : 'bg-light text-dark border' }}">{{ $row->fund_group->label() }}</span></td>
                            <td>@if ($row->restricted_office_id)<span class="badge bg-danger-subtle text-danger border"><i class="fas fa-lock me-1"></i>{{ $row->restrictedOffice?->shortName() }} only</span>@else<span class="text-muted">Any office</span>@endif</td>
                        @endif
                        @if ($type === 'item-categories')
                            <td>{!! $row->expenseClass ? e($row->expenseClass->name) : '<span class="text-muted">—</span>' !!}</td>
                            <td>@if ($row->restricted_office_id)<span class="badge bg-danger-subtle text-danger border"><i class="fas fa-lock me-1"></i>{{ $row->restrictionLabel() }}</span>@else<span class="text-muted">Any office</span>@endif</td>
                        @endif
                        <td class="text-center"><span class="badge {{ $row->is_active ? 'bg-success' : 'bg-secondary' }}">{{ $row->is_active ? 'Active' : 'Inactive' }}</span></td>
                        <td class="text-center">{{ $row->used_count }}</td>
                        <td class="pe-4 text-end text-nowrap">
                            <button class="btn btn-sm btn-link p-0 me-2 btn-edit" data-id="{{ $row->id }}" data-code="{{ $row->code }}" data-name="{{ $row->name }}" data-active="{{ $row->is_active ? 1 : 0 }}" @if ($hasFund) data-fund="{{ $row->fund_group->value }}" data-office="{{ $row->restricted_office_id }}" @endif @if ($type === 'item-categories') data-office="{{ $row->restricted_office_id }}" data-rfund="{{ $row->restricted_fund_group?->value }}" data-expense="{{ $row->expense_class_id }}" @endif @if ($type === 'expense-classes') data-order="{{ $row->sort_order }}" @endif title="Edit"><i class="fas fa-edit"></i></button>
                            @if ($row->used_count === 0)
                                <button class="btn btn-sm btn-link p-0 text-danger btn-delete" data-id="{{ $row->id }}" data-name="{{ $row->name }}" title="Delete"><i class="fas fa-trash-alt"></i></button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted py-4">Nothing yet.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="small text-muted px-4 py-2">Inactive entries are hidden from new PPMP and APP entries but stay on records that already use them.</div>
    </div>
</div>
</div>{{-- #lookup_view --}}

{{-- Its fields depend on the type: swapped with the table on a tab change --}}
<div id="lookup_modal_wrap">
<div class="modal fade" id="LOOKUP_MODAL" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content border-0 shadow" id="form_lookup" novalidate>
            <input type="hidden" name="type" value="{{ $type }}">
            <input type="hidden" name="id">
            <div class="modal-header bg-light py-3">
                <h5 class="modal-title fw-bold" id="lookup_title"></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4 small">
                <div class="mb-3">
                    <label class="form-label fw-semibold text-muted mb-1">Code</label>
                    <input type="text" name="code" class="form-control form-control-sm" placeholder="e.g. GAA2017-CA" required>
                    <div class="invalid-feedback"></div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold text-muted mb-1">Name (as printed)</label>
                    <input type="text" name="name" class="form-control form-control-sm" placeholder="e.g. GAA 2017 - Continuing Appropriation" required>
                    <div class="invalid-feedback"></div>
                </div>
                @if ($hasFund)
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-muted mb-1">{{ $type === 'departments' ? 'Budget fund' : 'APP' }}</label>
                        <select name="fund_group" class="form-select form-select-sm">
                            @foreach (\App\Enums\FundGroup::cases() as $fund)
                                <option value="{{ $fund->value }}">{{ $fund->label() }}{{ $type === 'departments' ? '' : ' APP' }}</option>
                            @endforeach
                        </select>
                        <div class="invalid-feedback"></div>
                        <div class="form-text">{{ $type === 'departments' ? 'The department receives its budget allocation in this fund; its offices can only use this fund\'s sources.' : 'PPMP projects with this fund source go to the COB or the SIDA APP.' }}</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-muted mb-1">Used only by</label>
                        <select name="restricted_office_id" class="form-select form-select-sm">
                            <option value="">Any office</option>
                            @foreach ($offices as $office)<option value="{{ $office->id }}">{{ $office->label() }}</option>@endforeach
                        </select>
                        <div class="invalid-feedback"></div>
                        <div class="form-text">E.g. Corporate(BRDE): only the BRDE section (and units under it) can pick it in their PPMP. Projects already on it keep it.</div>
                    </div>
                @endif
                @if ($type === 'expense-classes')
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-muted mb-1">Order</label>
                        <input type="number" name="sort_order" min="0" max="9999" class="form-control form-control-sm" style="max-width: 120px;" placeholder="last">
                        <div class="invalid-feedback"></div>
                        <div class="form-text">Column order on the Details of MOOE (Form B), smallest first. Leave blank to put a new class last.</div>
                    </div>
                @endif
                @if ($type === 'item-categories')
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-muted mb-1">Expense class (MOOE)</label>
                        <select name="expense_class_id" class="form-select form-select-sm">
                            <option value="">None</option>
                            @foreach ($expenseClasses as $class)<option value="{{ $class->id }}">{{ $class->name }}</option>@endforeach
                        </select>
                        <div class="invalid-feedback"></div>
                        <div class="form-text">A MOOE project on a standard item of this category starts with this expense class (e.g. Office Supplies → Office Supplies Expenses). The office can change it.</div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-7">
                            <label class="form-label fw-semibold text-muted mb-1">Procured only by</label>
                            <select name="restricted_office_id" class="form-select form-select-sm">
                                <option value="">Any office</option>
                                @foreach ($offices as $office)<option value="{{ $office->id }}">{{ $office->label() }}</option>@endforeach
                            </select>
                            <div class="invalid-feedback"></div>
                        </div>
                        <div class="col-5">
                            <label class="form-label fw-semibold text-muted mb-1">For</label>
                            <select name="restricted_fund_group" class="form-select form-select-sm">
                                <option value="">Every fund</option>
                                @foreach (\App\Enums\FundGroup::cases() as $fund)<option value="{{ $fund->value }}">{{ $fund->label() }} only</option>@endforeach
                            </select>
                            <div class="invalid-feedback"></div>
                        </div>
                        <div class="col-12 form-text">E.g. ICT Equipment: procured only by MIS, for COB only (SIDA departments still buy their own ICT). Other offices cannot pick these standard items in their PPMP.</div>
                    </div>
                @endif
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="is_active" value="1" id="lookup_active">
                    <label class="form-check-label" for="lookup_active">Active</label>
                </div>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-sm btn-light border" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-sm btn-primary px-3"><i class="fas fa-save me-1"></i> Save</button>
            </div>
        </form>
    </div>
</div>
</div>{{-- #lookup_modal_wrap --}}
@endsection

@push('script')
<script type="text/javascript">
document.addEventListener('DOMContentLoaded', function () {
    const csrf = '{{ csrf_token() }}';
    // The view and the modal are swapped on a tab change: always look them up fresh
    const view = () => $('#lookup_view');
    const modal = () => bootstrap.Modal.getOrCreateInstance(document.getElementById('LOOKUP_MODAL'));

    function open(data) {
        const form = $('#form_lookup');
        form.find('.is-invalid').removeClass('is-invalid');
        form.find('[name=id]').val(data.id || '');
        form.find('[name=code]').val(data.code || '');
        form.find('[name=name]').val(data.name || '');
        form.find('[name=is_active]').prop('checked', data.active === undefined ? true : data.active == 1);
        form.find('[name=fund_group]').val(data.fund || 'regular');
        form.find('[name=restricted_office_id]').val(data.office || '');
        form.find('[name=restricted_fund_group]').val(data.rfund || '');
        form.find('[name=expense_class_id]').val(data.expense || '');
        form.find('[name=sort_order]').val(data.order ?? '');
        const singular = view().data('singular');
        $('#lookup_title').text((data.id ? 'Edit ' : 'Add ') + singular);
        modal().show();
    }

    /**
     * Load a lookup type's page and swap in its table (and, on a tab change, its modal),
     * keeping the scroll position. Falls back to a normal page load if anything goes wrong.
     */
    function load(url, withModal) {
        view().css({ opacity: .6, pointerEvents: 'none' });
        return $.get(url)
            .done(function (html) {
                const page = $('<div>').append($.parseHTML(html));
                const fresh = page.find('#lookup_view');
                if (!fresh.length) { window.location.assign(url); return; }
                view().replaceWith(fresh);
                if (withModal) {
                    const old = bootstrap.Modal.getInstance(document.getElementById('LOOKUP_MODAL'));
                    if (old) old.dispose();
                    $('#lookup_modal_wrap').replaceWith(page.find('#lookup_modal_wrap'));
                }
            })
            .fail(() => window.location.assign(url))
            .always(() => view().css({ opacity: '', pointerEvents: '' }));
    }

    // After an add, edit or delete: the same type again, for the new counts
    function reloadTable() { load(window.location.href, false); }

    // Switching type: no full page reload; the address bar follows, so back / refresh still work
    $(document).on('click', '.lookup-tab', function (e) {
        if (e.ctrlKey || e.metaKey || e.shiftKey || e.button === 1 || $(this).hasClass('active')) {
            if ($(this).hasClass('active')) e.preventDefault();
            return;
        }
        e.preventDefault();
        const url = this.href;
        load(url, true).done(() => history.pushState({ lookups: true }, '', url));
    });
    window.addEventListener('popstate', () => load(window.location.href, true));

    $(document).on('click', '#btn_add', () => open({}));
    $(document).on('click', '.btn-edit', function () { open($(this).data()); });

    $(document).on('submit', '#form_lookup', function (e) {
        e.preventDefault();
        const form = $(this);
        form.find('.is-invalid').removeClass('is-invalid');
        $.post('{{ route("core.lookups.store") }}', form.serialize() + '&_token=' + csrf + (form.find('[name=is_active]').is(':checked') ? '' : '&is_active=0'))
            .done(function (res) { toastr.success(res.message, 'Saved'); modal().hide(); reloadTable(); })
            .fail(function (xhr) {
                const res = xhr.responseJSON || {};
                $.each(res.errors || {}, (key, messages) => form.find('[name="' + key + '"]').addClass('is-invalid').siblings('.invalid-feedback').text(messages[0]));
                if (!res.errors) toastr.error(res.message || 'Something went wrong.', 'Error');
            });
    });

    $(document).on('click', '.btn-delete', function () {
        const id = $(this).data('id');
        Swal.fire({ title: 'Delete "' + $(this).data('name') + '"?', icon: 'warning', showCancelButton: true, confirmButtonColor: '#ef4444', confirmButtonText: 'Delete', reverseButtons: true })
            .then((r) => {
                if (!r.isConfirmed) return;
                $.ajax({ url: '{{ route("core.lookups.destroy") }}', type: 'POST', data: { _token: csrf, _method: 'DELETE', type: view().data('type'), id: id } })
                    .done((res) => { toastr.success(res.message, 'Deleted'); reloadTable(); })
                    .fail((xhr) => toastr.error(xhr.responseJSON?.message ?? 'Could not delete.', 'Error'));
            });
    });
});
</script>
@endpush
