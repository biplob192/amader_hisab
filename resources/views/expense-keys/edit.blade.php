@extends('layouts.authenticated')
@section('title', 'Edit Expense Key')
@section('page-content')
    <header class="dashboard-header"><div><span class="eyebrow login-eyebrow">FAMILY FINANCES</span><h1>Edit expense key</h1><p>Update {{ $expenseKey->name }}.</p></div><a class="text-link" href="{{ route('expense-keys.index') }}">&#8592; All expense keys</a></header>
    <section class="form-card"><form method="POST" action="{{ route('expense-keys.update', $expenseKey) }}" class="expense-form">@csrf @method('PUT')
        <div class="form-field"><label for="name">Name</label><input class="text-input" id="name" name="name" type="text" maxlength="255" value="{{ old('name', $expenseKey->name) }}" required autofocus>@error('name')<span class="field-error">{{ $message }}</span>@enderror</div>
        <div class="form-field"><label for="status">Status</label><select class="text-input" id="status" name="status" required><option value="1" @selected((string) old('status', (int) $expenseKey->status) === '1')>Active</option><option value="0" @selected((string) old('status', (int) $expenseKey->status) === '0')>Inactive</option></select>@error('status')<span class="field-error">{{ $message }}</span>@enderror</div>
        <div class="form-actions"><a class="cancel-action" href="{{ route('expense-keys.index') }}">Cancel</a><button class="primary-action" type="submit">Save changes <span aria-hidden="true">&#8594;</span></button></div>
    </form></section>
@endsection
