@extends('layouts.admin')

@section('title', 'Add-ons')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Manage</span>
        <h1>Add-ons.</h1>
        <p>One-time extras that customers can tick when they add a hosting plan to the cart. Each extra becomes its own order line and counts for tax.</p>
    </div>
</div>

<div class="card" style="margin-bottom: 20px;">
    <span class="eyebrow">New extra</span>
    <form method="POST" action="{{ route('admin.addons.store') }}" style="margin-top: 16px;">
        @csrf
        <div class="form-grid">
            <div class="field">
                <label for="name">Name</label>
                <input id="name" type="text" name="name" value="{{ old('name') }}" class="input" required maxlength="100" placeholder="Extra 10 GB disk">
                @error('name') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="price">Price (USD, one-time)</label>
                <input id="price" type="number" name="price" value="{{ old('price') }}" class="input" required min="0" max="99999" step="0.01" placeholder="9.00">
                @error('price') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field full">
                <label for="description">Short description (optional)</label>
                <input id="description" type="text" name="description" value="{{ old('description') }}" class="input" maxlength="500" placeholder="Added to your account after payment.">
                @error('description') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="sort_order">Sort order</label>
                <input id="sort_order" type="number" name="sort_order" value="{{ old('sort_order', 0) }}" class="input" min="0" max="9999">
            </div>
            <div class="field">
                <label for="is_active">Show on the plans page</label>
                <label style="display: flex; gap: 8px; align-items: center; font-size: 14px;">
                    <input id="is_active" type="checkbox" name="is_active" value="1" checked> Visible to customers
                </label>
            </div>
        </div>
        <div class="form-actions" style="margin-top: 14px;">
            <button type="submit" class="btn btn-light btn-sm">Add extra</button>
        </div>
    </form>
</div>

@if ($addons->isEmpty())
    <div class="card empty">No extras yet. Add one above. Customers can then tick it under a hosting plan.</div>
@else
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Extra</th>
                    <th>Price</th>
                    <th>Status</th>
                    <th>Order</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($addons as $addon)
                    <tr>
                        <td>
                            <div class="cell-title">{{ $addon->name }}</div>
                            @if ($addon->description)
                                <div class="cell-sub">{{ $addon->description }}</div>
                            @endif
                            <details style="margin-top: 8px;">
                                <summary class="hint" style="cursor: pointer;">Edit</summary>
                                <form method="POST" action="{{ route('admin.addons.update', $addon) }}" style="margin-top: 10px; min-width: 240px;">
                                    @csrf
                                    @method('PUT')
                                    <div class="field">
                                        <label for="name-{{ $addon->id }}">Name</label>
                                        <input id="name-{{ $addon->id }}" type="text" name="name" value="{{ $addon->name }}" class="input" required maxlength="100">
                                    </div>
                                    <div class="field" style="margin-top: 8px;">
                                        <label for="description-{{ $addon->id }}">Description</label>
                                        <input id="description-{{ $addon->id }}" type="text" name="description" value="{{ $addon->description }}" class="input" maxlength="500">
                                    </div>
                                    <div class="field" style="margin-top: 8px;">
                                        <label for="price-{{ $addon->id }}">Price (USD)</label>
                                        <input id="price-{{ $addon->id }}" type="number" name="price" value="{{ $addon->price }}" class="input" required min="0" max="99999" step="0.01">
                                    </div>
                                    <div class="field" style="margin-top: 8px;">
                                        <label for="sort_order-{{ $addon->id }}">Sort order</label>
                                        <input id="sort_order-{{ $addon->id }}" type="number" name="sort_order" value="{{ $addon->sort_order }}" class="input" min="0" max="9999">
                                    </div>
                                    <div class="field" style="margin-top: 8px;">
                                        <label style="display: flex; gap: 8px; align-items: center; font-size: 14px;">
                                            <input type="checkbox" name="is_active" value="1" @checked($addon->is_active)> Visible to customers
                                        </label>
                                    </div>
                                    <button type="submit" class="btn btn-light btn-sm" style="margin-top: 10px;">Save changes</button>
                                </form>
                            </details>
                        </td>
                        <td class="num">${{ number_format((float) $addon->price, 2) }}</td>
                        <td><span class="badge badge-{{ $addon->is_active ? 'active' : 'cancelled' }}">{{ $addon->is_active ? 'Active' : 'Hidden' }}</span></td>
                        <td class="num muted">{{ $addon->sort_order }}</td>
                        <td>
                            <form method="POST" action="{{ route('admin.addons.destroy', $addon) }}" onsubmit="return confirm('Delete extra {{ $addon->name }}? Saved carts that hold it will ask the customer to remove it.');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
@endsection
