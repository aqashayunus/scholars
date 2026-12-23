<x-dashboard-layout>
    <x-slot name="title">Children's Fees & Invoices</x-slot>
    <x-slot name="sidebar">
        @include('parent.partials.sidebar')
    </x-slot>

    <div class="space-y-6" x-data="{ selectedInvoices: [], toggleInvoice(id) { if(this.selectedInvoices.includes(id)) { this.selectedInvoices = this.selectedInvoices.filter(i => i !== id) } else { this.selectedInvoices.push(id) } } }">

        {{-- ── Header ── --}}
        <div class="max-md:hidden flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h2 class="font-heading font-black text-2xl text-gray-900">Children's Fees & Invoices</h2>
                <p class="text-xs text-gray-500 font-medium mt-0.5">View and pay invoices for your registered children.</p>
            </div>
            {{-- Multi-invoice Checkout Button --}}
            <div x-show="selectedInvoices.length > 0" x-cloak>
                <form action="{{ route('parent.fees.checkout') }}" method="POST">
                    @csrf
                    <template x-for="id in selectedInvoices">
                        <input type="hidden" name="invoice_ids[]" :value="id">
                    </template>
                    <button type="submit"
                        class="inline-flex items-center gap-2 bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-sm px-5 py-2.5 rounded-xl shadow-sm transition-colors">
                        Pay Selected (<span x-text="selectedInvoices.length"></span> invoices)
                    </button>
                </form>
            </div>
        </div>

        @if(session('success'))
            <div class="bg-green-50 border border-green-200 text-green-800 rounded-xl px-4 py-3 text-sm font-medium">✓ {{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="bg-red-50 border border-red-200 text-red-800 rounded-xl px-4 py-3 text-sm font-medium">✗ {{ session('error') }}</div>
        @endif
        @if(session('info'))
            <div class="bg-blue-50 border border-blue-200 text-blue-800 rounded-xl px-4 py-3 text-sm font-medium">ⓘ {{ session('info') }}</div>
        @endif

        {{-- ── Phone: what to pay, then one row per invoice ── --}}
        @php
            $phoneInvoices = $children->flatMap(fn ($c) => $c->invoices->each(fn ($inv) => $inv->setRelation('student', $c)))
                ->sortByDesc('created_at')->values();
            $phoneUnpaid = $phoneInvoices->filter(fn ($inv) => $inv->requiresPayment())->sortBy(fn ($inv) => $inv->due_date?->timestamp ?? PHP_INT_MAX)->values();
            $phoneToPay = $phoneUnpaid->sum('outstanding_amount');
            $phoneFirst = $phoneUnpaid->first();
        @endphp
        @if($children->isNotEmpty())
        <div class="m-only flex flex-col gap-4" x-data="{ show: @js($phoneUnpaid->isNotEmpty() ? 'due' : 'all') }">
            <section class="m-hero" aria-label="To pay">
                    <p class="m-hero-label">To pay</p>
                    <p class="m-hero-title">RM {{ number_format($phoneToPay, 2) }}</p>
                    <p class="m-hero-meta">
                        @if($phoneUnpaid->count() === 1)
                            {{ \App\Support\ShortName::own($phoneFirst->student->user->name ?? 'Your child') }}{{ $phoneFirst->due_date ? ', due '.$phoneFirst->due_date->format('D j M') : '' }}
                        @elseif($phoneUnpaid->count() > 1)
                            {{ $phoneUnpaid->count() }} unpaid invoices. Open one to pay it.
                        @else
                            Nothing to pay right now
                        @endif
                    </p>
                @if($phoneUnpaid->count() === 1)
                    <a href="{{ route('parent.fees.show', $phoneFirst) }}" class="m-hero-btn">Pay RM {{ number_format($phoneFirst->outstanding_amount, 2) }}</a>
                @endif
            </section>

            <div class="m-seg" style="--n: 3" role="group" aria-label="Show">
                <button type="button" @click="show = 'due'" :aria-pressed="show === 'due'">To pay {{ $phoneUnpaid->count() }}</button>
                <button type="button" @click="show = 'paid'" :aria-pressed="show === 'paid'">Paid {{ $phoneInvoices->where('status', \App\Enums\InvoiceStatus::Paid)->count() }}</button>
                <button type="button" @click="show = 'all'" :aria-pressed="show === 'all'">All</button>
            </div>

            <div class="m-list">
                @forelse($phoneInvoices as $invoice)
                    @php
                        $pill = match ($invoice->status) {
                            \App\Enums\InvoiceStatus::Paid => 'm-pill--good',
                            \App\Enums\InvoiceStatus::Overdue => 'm-pill--bad',
                            \App\Enums\InvoiceStatus::PartiallyPaid => 'm-pill--warn',
                            \App\Enums\InvoiceStatus::Cancelled => '',
                            default => $invoice->isPastDue() ? 'm-pill--bad' : 'm-pill--info',
                        };
                        $group = $invoice->requiresPayment() ? 'due' : ($invoice->status === \App\Enums\InvoiceStatus::Paid ? 'paid' : 'other');
                        $amount = $invoice->requiresPayment() ? $invoice->outstanding_amount : $invoice->total_amount;
                    @endphp
                    <a href="{{ route('parent.fees.show', $invoice) }}" class="m-row" x-show="show === 'all' || show === @js($group)">
                        <x-mobile-tile icon="fee" :color="$invoice->requiresPayment() ? '#2563eb' : '#059669'" />
                        <span class="m-row-body">
                            <span class="m-row-title">{{ $invoice->billing_period ?? $invoice->invoice_number }}</span>
                            <span class="m-row-sub">
                                {{ collect([
                                    $children->count() > 1 ? \App\Support\ShortName::first($invoice->student->user->name ?? '') : null,
                                    $invoice->due_date && $invoice->requiresPayment() ? ($children->count() > 1 ? 'due ' : 'Due ').$invoice->due_date->format('j M Y') : null,
                                ])->filter()->join(', ') ?: $invoice->invoice_number }}
                            </span>
                        </span>
                        <span class="m-row-end"><b>RM {{ number_format($amount, 2) }}</b><span class="m-pill {{ $pill }}">{{ $invoice->isPastDue() && $invoice->requiresPayment() ? 'Overdue' : $invoice->status_label }}</span></span>
                    </a>
                @empty
                    <p class="m-empty">No invoices yet. They appear here when your child's subject enrolment is confirmed.</p>
                @endforelse
                @if($phoneInvoices->isNotEmpty() && $phoneUnpaid->isEmpty())
                    <p class="m-empty" x-show="show === 'due'" x-cloak>Nothing to pay right now.</p>
                @endif
                @if($phoneInvoices->isNotEmpty() && $phoneInvoices->where('status', \App\Enums\InvoiceStatus::Paid)->isEmpty())
                    <p class="m-empty" x-show="show === 'paid'" x-cloak>No paid invoices yet.</p>
                @endif
            </div>

            <section class="m-block">
                <h2 class="m-group">Other ways to pay or get help</h2>
                <div class="m-list">
                    <a href="{{ route('parent.payments') }}" class="m-row">
                        <span class="m-avatar m-avatar--square"><x-mobile-icon name="fee" /></span>
                        <span class="m-row-body">
                            <span class="m-row-title">Payment history and receipts</span>
                            <span class="m-row-sub">Bank transfer details are on each invoice</span>
                        </span>
                        <x-mobile-icon name="next" class="w-[18px] h-[18px] shrink-0 text-gray-500" />
                    </a>
                    @if(config('company.phone'))
                        <a href="tel:{{ config('company.phone_tel') }}" class="m-row">
                            <span class="m-avatar m-avatar--square"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg></span>
                            <span class="m-row-body">
                                <span class="m-row-title">Call billing</span>
                                <span class="m-row-sub">{{ config('company.phone') }}</span>
                            </span>
                        </a>
                    @endif
                </div>
            </section>
        </div>
        @endif

        {{-- ── Per-child Invoice Sections ── --}}
        @forelse($children as $child)
        <div class="max-md:hidden bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
            {{-- Child Header --}}
            <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between bg-gray-50">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-full bg-indigo-100 flex items-center justify-center font-bold text-indigo-700 text-sm">
                        {{ strtoupper(substr($child->user->name ?? 'S', 0, 1)) }}
                    </div>
                    <div>
                        <p class="font-bold text-gray-900 text-sm">{{ $child->user->name ?? 'Student' }}</p>
                        <p class="text-xs text-gray-400">{{ $child->level ?? '' }}</p>
                    </div>
                </div>
                @php
                    $childOutstanding = $child->invoices->whereIn('status', \App\Enums\InvoiceStatus::unpaidStatuses())->sum('outstanding_amount');
                @endphp
                @if($childOutstanding > 0)
                    <span class="text-sm font-bold text-red-600">RM {{ number_format($childOutstanding, 2) }} outstanding</span>
                @else
                    <span class="text-sm font-semibold text-green-600">All paid ✓</span>
                @endif
            </div>

            @if($child->invoices->isEmpty())
                <div class="px-6 py-8 text-center text-gray-400 text-sm">No invoices yet for this student.</div>
            @else
                <div class="overflow-x-auto">
                    <table data-tools-search="Search invoice or period..." data-tools-filters="Status|Period" class="w-full text-sm">
                        <thead class="border-b border-gray-100">
                            <tr>
                                <th class="px-4 py-3 text-left w-10"></th>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-400 uppercase">Invoice</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-400 uppercase">Period</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-400 uppercase">Due Date</th>
                                <th class="px-4 py-3 text-right text-xs font-semibold text-gray-400 uppercase">Total</th>
                                <th class="px-4 py-3 text-right text-xs font-semibold text-gray-400 uppercase">Outstanding</th>
                                <th class="px-4 py-3 text-center text-xs font-semibold text-gray-400 uppercase">Status</th>
                                <th class="px-4 py-3 text-center text-xs font-semibold text-gray-400 uppercase">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-50">
                            @foreach($child->invoices->sortByDesc('created_at') as $invoice)
                            <tr class="hover:bg-gray-50/50 transition-colors">
                                <td class="px-4 py-3 text-center">
                                    @if($invoice->requiresPayment())
                                    <input type="checkbox"
                                           @change="toggleInvoice({{ $invoice->id }})"
                                           :checked="selectedInvoices.includes({{ $invoice->id }})"
                                           class="w-4 h-4 rounded text-indigo-600 border-gray-300 cursor-pointer">
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <p class="font-bold text-gray-900 text-xs">{{ $invoice->invoice_number }}</p>
                                    <p class="text-xs text-gray-400">{{ $invoice->items->count() }} subject(s)</p>
                                </td>
                                <td class="px-4 py-3 text-gray-600 text-xs">{{ $invoice->billing_period ?? '—' }}</td>
                                <td class="px-4 py-3 text-xs text-gray-600">
                                    {{ $invoice->due_date?->format('d M Y') ?? '—' }}
                                    @if($invoice->isPastDue())
                                        <span class="block text-red-500 font-semibold">Overdue</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right font-semibold text-gray-900 text-xs">RM {{ number_format($invoice->total_amount, 2) }}</td>
                                <td class="px-4 py-3 text-right font-bold text-xs {{ $invoice->outstanding_amount > 0 ? 'text-red-600' : 'text-green-600' }}">
                                    RM {{ number_format($invoice->outstanding_amount, 2) }}
                                </td>
                                <td class="px-4 py-3 text-center">
                                    @php
                                        $badge = match($invoice->status) {
                                            \App\Enums\InvoiceStatus::Paid => 'bg-green-100 text-green-700',
                                            \App\Enums\InvoiceStatus::Overdue => 'bg-red-100 text-red-700',
                                            \App\Enums\InvoiceStatus::PartiallyPaid => 'bg-amber-100 text-amber-700',
                                            \App\Enums\InvoiceStatus::Cancelled => 'bg-gray-100 text-gray-500',
                                            default => 'bg-blue-100 text-blue-700',
                                        };
                                    @endphp
                                    <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold {{ $badge }}">
                                        {{ $invoice->status_label }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-center">
                                    <a href="{{ route('parent.fees.show', $invoice) }}"
                                       class="inline-flex items-center bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold px-3 py-1.5 rounded-lg transition-colors">
                                        View
                                    </a>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @empty
            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm px-8 py-16 text-center">
                <p class="text-gray-500 font-medium">No children linked to your account yet.</p>
                <p class="text-gray-400 text-sm mt-1">Link a child to your account from your dashboard.</p>
            </div>
        @endforelse

    </div>
</x-dashboard-layout>
