<x-teacher-layout>
    <x-slot name="title">Class Fee Claims - Teacher Portal</x-slot>

    @php
        $currency = 'RM';
        $mappedClaims = $claims->map(function($c) use ($teacher) {
            return [
                'id' => $c->id,
                'claim_number' => $c->claim_number,
                'subject_name' => $c->subject_name,
                'class_title' => $c->class_title,
                'class_date' => $c->class_date ? $c->class_date->format('d M Y') : '—',
                'class_date_formatted' => $c->class_date ? $c->class_date->format('d M Y') : '—',
                'created_at_formatted' => $c->created_at ? $c->created_at->format('d M Y') : '',
                'duration_minutes' => $c->duration_minutes,
                'amount' => (float) $c->amount,
                'amount_formatted' => number_format($c->amount, 2),
                'status' => $c->status,
                'bank_name' => $c->bank_name ?: ($teacher->bank_name ?? '—'),
                'bank_account_number' => $c->bank_account_number ?: ($teacher->bank_account_number ?? '—'),
                'bank_account_holder' => $c->bank_account_holder ?: ($teacher->bank_account_holder ?: ($teacher->user->name ?? 'Teacher')),
                'payment_method' => $c->payment_method,
                'payment_reference' => $c->payment_reference,
                'payment_proof_url' => $c->payment_proof_path ? route('teacher.claims.payment-proof', $c->id) : null,
                'paid_at' => $c->paid_at ? (is_string($c->paid_at) ? $c->paid_at : $c->paid_at->format('d M Y')) : null,
                'admin_notes' => $c->admin_notes,
                'teacher_notes' => $c->teacher_notes,
                'live_class_id' => $c->live_class_id,
                'signed_at' => $c->signed_at?->format('d M Y, g:i A'),
            ];
        });
    @endphp

    <div x-data="{
        showClaimModal: false,
        showDetailModal: false,
        showBankModal: false,
        showSignatureModal: false,
        hasSignature: @js((bool) $signatureDataUri),
        signatureUrl: @js($signatureDataUri),
        declared: false,
        activeClaim: null,
        filterStatus: 'all',
        searchQuery: '',
        selectedLiveClassId: '',
        ratePerClass: {{ number_format($ratePerClass, 2, '.', '') }},
        hasBank: @js(! empty($teacher->bank_name) && ! empty($teacher->bank_account_number)),
        completedClasses: @js($completedClasses),
        claimedIds: @js($claimedLiveClassIds),
        claims: {{ \Illuminate\Support\Js::from($mappedClaims) }},
        perPage: 10,
        currentPage: 1,

        get filteredClaims() {
            return this.claims.filter(c => {
                const query = this.searchQuery.trim().toLowerCase();
                const matchesQuery = !query ||
                    (c.claim_number && c.claim_number.toLowerCase().includes(query)) ||
                    (c.subject_name && c.subject_name.toLowerCase().includes(query)) ||
                    (c.class_title && c.class_title.toLowerCase().includes(query)) ||
                    (c.status && c.status.toLowerCase().includes(query));

                const matchesStatus = this.filterStatus === 'all' || c.status.toLowerCase() === this.filterStatus.toLowerCase();

                return matchesQuery && matchesStatus;
            });
        },
        get totalPages() {
            return Math.max(1, Math.ceil(this.filteredClaims.length / this.perPage));
        },
        get paginatedClaims() {
            if (this.currentPage > this.totalPages) {
                this.currentPage = 1;
            }
            const start = (this.currentPage - 1) * this.perPage;
            return this.filteredClaims.slice(start, start + this.perPage);
        },
        get startIndex() {
            if (this.filteredClaims.length === 0) return 0;
            return (this.currentPage - 1) * this.perPage + 1;
        },
        get endIndex() {
            return Math.min(this.currentPage * this.perPage, this.filteredClaims.length);
        },
        goToPage(p) {
            if (p >= 1 && p <= this.totalPages) {
                this.currentPage = p;
            }
        },
        resetFilters() {
            this.searchQuery = '';
            this.filterStatus = 'all';
            this.currentPage = 1;
        },

        get selectedClass() {
            return this.completedClasses.find(c => c.id == this.selectedLiveClassId) || null;
        },
        classSubject(cls) {
            return cls?.course?.subject?.display_name || cls?.course?.subject?.name || cls?.course?.title || 'Class';
        },
        classDate(cls) {
            if (!cls?.scheduled_at) return '';
            return new Date(cls.scheduled_at).toLocaleString('en-MY', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit' });
        },

        viewClaimDetails(claim) {
            this.activeClaim = claim;
            this.showDetailModal = true;
        }
    }" class="space-y-6">

        {{-- Flash Alerts --}}
        @if(session('success'))
            <div class="p-4 bg-emerald-50 border border-emerald-200 rounded-2xl text-emerald-800 text-xs sm:text-sm font-semibold flex items-center justify-between shadow-2xs">
                <div class="flex items-center gap-2.5">
                    <svg class="w-5 h-5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    <span>{{ session('success') }}</span>
                </div>
            </div>
        @endif

        @if(isset($errors) && $errors->any())
            <div class="p-4 bg-rose-50 border border-rose-200 rounded-2xl text-rose-800 text-xs sm:text-sm font-medium shadow-2xs space-y-1">
                <div class="flex items-center gap-2 font-bold text-rose-900">
                    <svg class="w-4 h-4 text-rose-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    <span>Unable to submit claim:</span>
                </div>
                <ul class="list-disc list-inside text-xs text-rose-700 pl-1 space-y-0.5">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Bank Account Configuration Reminder (if not configured) --}}
        @if(empty($teacher->bank_name) || empty($teacher->bank_account_number))
            <div class="p-4 bg-amber-50 border border-amber-200 rounded-3xl text-amber-900 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 shadow-2xs">
                <div class="flex items-start sm:items-center gap-3">
                    <div class="w-9 h-9 rounded-2xl bg-amber-100 text-amber-700 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    </div>
                    <div>
                        <div class="text-xs sm:text-sm font-extrabold text-amber-950">Bank Account Details Required for Claim Payouts</div>
                        <div class="text-[11px] text-amber-800 font-medium mt-0.5">Please add your bank name and account number so payments can be processed promptly upon admin authorization.</div>
                    </div>
                </div>
                <button type="button" @click="showBankModal = true"
                   class="shrink-0 px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white rounded-xl text-xs font-bold transition-colors shadow-2xs cursor-pointer">
                    Set Up Bank Details
                </button>
            </div>
        @endif

        {{-- ── HEADER SECTION (Same like other Teacher Portal pages) ── --}}
        <div class="m-head bg-white rounded-3xl p-6 border border-gray-100 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h1 class="font-heading font-black text-2xl text-gray-900">Class Fee Claims</h1>
                <p class="text-xs text-gray-500 font-medium mt-0.5">Submit your completed teaching sessions to request approval and payout authorization from the admin team.</p>
            </div>

            <button type="button"
                    @click="showClaimModal = true"
                    class="py-2.5 px-5 bg-blue-600 hover:bg-blue-700 active:scale-95 text-white rounded-2xl text-xs font-extrabold shadow-sm transition-all cursor-pointer shrink-0 inline-flex items-center gap-1.5">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                <span>Submit New Claim</span>
            </button>
        </div>

        {{-- ── 1. KPI SUMMARY CARDS (Tasks & Assessments style) ── --}}
        <div class="m-stats m-stats--2x2 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            {{-- Total Claims --}}
            <div class="bg-white rounded-3xl p-4 border border-gray-100 shadow-sm flex items-center gap-3 hover:shadow-md transition-all">
                <div class="w-10 h-10 rounded-2xl bg-slate-900 text-white flex items-center justify-center shrink-0 shadow-md">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                </div>
                <div class="min-w-0">
                    <p class="text-xl font-black text-gray-900 truncate">RM {{ number_format($stats['total_amount'], 2) }}</p>
                    <p class="text-[11px] font-bold text-gray-400">Total Claims</p>
                    <p class="text-[10px] text-gray-500 font-medium">{{ $stats['total_claims'] }} submission{{ $stats['total_claims'] === 1 ? '' : 's' }} recorded</p>
                </div>
            </div>

            {{-- Pending Approval --}}
            <div class="bg-white rounded-3xl p-4 border border-gray-100 shadow-sm flex items-center gap-3 hover:shadow-md transition-all">
                <div class="w-10 h-10 rounded-2xl bg-amber-500 text-white flex items-center justify-center shrink-0 shadow-md shadow-amber-500/20">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
                <div class="min-w-0">
                    <p class="text-xl font-black text-amber-600 truncate">RM {{ number_format($stats['pending_amount'], 2) }}</p>
                    <p class="text-[11px] font-bold text-gray-400">Pending Approval</p>
                    <p class="text-[10px] text-gray-500 font-medium">{{ $stats['pending_count'] }} awaiting review</p>
                </div>
            </div>

            {{-- Approved (Queued) --}}
            <div class="bg-white rounded-3xl p-4 border border-gray-100 shadow-sm flex items-center gap-3 hover:shadow-md transition-all">
                <div class="w-10 h-10 rounded-2xl bg-blue-600 text-white flex items-center justify-center shrink-0 shadow-md shadow-blue-500/20">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
                <div class="min-w-0">
                    <p class="text-xl font-black text-blue-600 truncate">RM {{ number_format($stats['approved_amount'], 2) }}</p>
                    <p class="text-[11px] font-bold text-gray-400">Approved (Queued)</p>
                    <p class="text-[10px] text-gray-500 font-medium">{{ $stats['approved_count'] }} ready for payout</p>
                </div>
            </div>

            {{-- Paid Out --}}
            <div class="bg-white rounded-3xl p-4 border border-gray-100 shadow-sm flex items-center gap-3 hover:shadow-md transition-all">
                <div class="w-10 h-10 rounded-2xl bg-emerald-600 text-white flex items-center justify-center shrink-0 shadow-md shadow-emerald-500/20">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                </div>
                <div class="min-w-0">
                    <p class="text-xl font-black text-emerald-600 truncate">RM {{ number_format($stats['paid_amount'], 2) }}</p>
                    <p class="text-[11px] font-bold text-gray-400">Paid Out</p>
                    <p class="text-[10px] text-gray-500 font-medium">{{ $stats['paid_count'] }} transferred</p>
                </div>
            </div>
        </div>

        {{-- ── 2. SEARCH & FILTER BAR (Matching Students & Tasks) ── --}}
        <div class="m-plain bg-white rounded-3xl p-5 border border-gray-100 shadow-sm">
            <div class="m-filters flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3">
                {{-- Search Bar --}}
                <div class="m-search relative flex-1 min-w-[220px]">
                    <input type="text" x-model="searchQuery" @input="currentPage = 1" placeholder="Search claim ref, subject, class title..." class="w-full bg-gray-50 border border-gray-200/80 rounded-2xl pl-9 pr-4 py-2.5 text-xs outline-none focus:ring-2 focus:ring-blue-500 font-medium">
                    <svg class="w-4 h-4 text-gray-400 absolute left-3 top-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </div>

                <x-mobile-filter-button active="filterStatus !== 'all'" />

                {{-- Status Filter Dropdown & Reset Button --}}
                <div class="flex items-center gap-2.5">
                    <div class="w-full sm:w-auto sm:min-w-[160px]">
                        <select x-model="filterStatus" @change="currentPage = 1" class="w-full bg-gray-50 border border-gray-200/80 rounded-2xl pl-3.5 pr-9 py-2.5 text-xs font-bold text-gray-700 outline-none cursor-pointer">
                            <option value="all">Status: All Statuses</option>
                            <option value="pending">Pending</option>
                            <option value="approved">Approved</option>
                            <option value="paid">Paid</option>
                            <option value="rejected">Rejected</option>
                        </select>
                    </div>

                    <button type="button" @click="resetFilters()" class="py-2.5 px-3.5 bg-gray-100 hover:bg-gray-200 text-gray-700 font-extrabold text-xs rounded-2xl transition-colors cursor-pointer shrink-0 inline-flex items-center justify-center gap-1" title="Reset all filters">
                        <svg class="w-3.5 h-3.5 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                        <span>Reset</span>
                    </button>
                </div>
            </div>
        </div>

        {{-- ── 3. CLAIMS ROSTER TABLE (Matching Students & Tasks tables) ── --}}
        <div class="m-plain bg-white rounded-3xl p-6 border border-gray-100 shadow-sm space-y-4">
            {{-- Phone list --}}
            <div class="m-only">
                <div class="m-list" x-show="paginatedClaims.length > 0">
                    <template x-for="claim in paginatedClaims" :key="claim.id">
                        <button type="button" class="m-row" @click.stop="viewClaimDetails(claim)">
                            <span class="m-avatar m-avatar--square"><x-mobile-icon name="fee" /></span>
                            <span class="m-row-body">
                                <span class="m-row-title" x-text="claim.class_title"></span>
                                <span class="m-row-sub" x-text="claim.class_date_formatted + ', RM ' + claim.amount_formatted"></span>
                            </span>
                            <span class="m-pill" :class="{ 'm-pill--warn': claim.status === 'pending', 'm-pill--info': claim.status === 'approved', 'm-pill--good': claim.status === 'paid', 'm-pill--bad': claim.status === 'rejected' }" x-text="claim.status.charAt(0).toUpperCase() + claim.status.slice(1)"></span>
                        </button>
                    </template>
                </div>
                <div class="m-list m-empty" x-show="claims.length === 0" x-cloak>No claims yet. Tap <strong>Submit New Claim</strong> after you finish a class.</div>
                <div class="m-list m-empty" x-show="claims.length > 0 &amp;&amp; filteredClaims.length === 0" x-cloak>
                    No claims match your search.
                    <button type="button" class="m-btn mt-4" @click="resetFilters()">Show all claims</button>
                </div>
            </div>

            <div class="max-md:hidden overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="border-b border-gray-200 text-gray-400 uppercase font-black text-[10px]">
                            <th class="py-3 px-4">Claim ID</th>
                            <th class="py-3 px-4">Subject &amp; Class</th>
                            <th class="py-3 px-4">Session Date</th>
                            <th class="py-3 px-4">Duration</th>
                            <th class="py-3 px-4">Fee Amount</th>
                            <th class="py-3 px-4">Status</th>
                            <th class="py-3 px-4">Remarks</th>
                            <th class="py-3 px-4 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 font-medium">
                        <template x-for="claim in paginatedClaims" :key="claim.id">
                            <tr class="hover:bg-gray-50/80 transition-colors">
                                {{-- Claim ID --}}
                                <td class="py-3.5 px-4 font-mono font-bold text-gray-900 whitespace-nowrap">
                                    <span x-text="'#' + claim.claim_number"></span>
                                    <span class="block text-[10px] text-gray-400 font-sans font-normal mt-0.5" x-text="'Submitted ' + claim.created_at_formatted"></span>
                                </td>

                                {{-- Subject & Class Title --}}
                                <td class="py-3.5 px-4 whitespace-nowrap max-w-[220px]">
                                    <div class="font-bold text-gray-900 truncate" :title="claim.class_title" x-text="claim.class_title"></div>
                                    <div class="text-[11px] text-gray-400 font-normal mt-0.5" x-text="claim.subject_name"></div>
                                </td>

                                {{-- Session Date --}}
                                <td class="py-3.5 px-4 whitespace-nowrap text-gray-700 font-medium" x-text="claim.class_date_formatted"></td>

                                {{-- Duration --}}
                                <td class="py-3.5 px-4 whitespace-nowrap text-gray-500 font-medium" x-text="claim.duration_minutes + ' mins'"></td>

                                {{-- Fee Amount --}}
                                <td class="py-3.5 px-4 whitespace-nowrap font-bold text-gray-900" x-text="'RM ' + claim.amount_formatted"></td>

                                {{-- Status (plain text, a small dot carries the colour) --}}
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <span class="inline-flex items-center gap-1.5 font-semibold text-gray-700">
                                        <span :class="{
                                            'bg-amber-500': claim.status === 'pending',
                                            'bg-blue-600': claim.status === 'approved',
                                            'bg-emerald-500': claim.status === 'paid',
                                            'bg-red-500': claim.status === 'rejected'
                                        }" class="w-1.5 h-1.5 rounded-full shrink-0"></span>
                                        <span x-text="claim.status === 'pending' ? 'Pending Review' : (claim.status.charAt(0).toUpperCase() + claim.status.slice(1))"></span>
                                    </span>
                                </td>

                                {{-- Remarks --}}
                                <td class="py-3.5 px-4 text-gray-500 max-w-[180px] truncate" :title="claim.admin_notes || (claim.status === 'paid' ? 'Transferred via ' + (claim.payment_method || 'Bank') : 'Under review by admin')">
                                    <template x-if="claim.status === 'paid'">
                                        <span x-text="'Paid: ' + (claim.payment_reference || 'Direct')"></span>
                                    </template>
                                    <template x-if="claim.status === 'rejected'">
                                        <span class="text-red-600" x-text="claim.admin_notes || 'Rejected'"></span>
                                    </template>
                                    <template x-if="claim.status === 'approved'">
                                        <span>Authorized for payout</span>
                                    </template>
                                    <template x-if="claim.status === 'pending'">
                                        <span class="text-gray-400">Under review</span>
                                    </template>
                                </td>

                                {{-- Actions --}}
                                <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                    <x-row-actions>
                                        <x-row-action icon="view" label="View claim details" x-on:click="viewClaimDetails(claim)" />
                                    </x-row-actions>
                                </td>
                            </tr>
                        </template>

                        {{-- Empty States --}}
                        <tr x-show="claims.length === 0">
                            <td colspan="8" class="py-8 text-center text-gray-400 font-semibold">
                                No class fee claims submitted yet. Click <strong>+ Submit New Claim</strong> to record your completed teaching sessions.
                            </td>
                        </tr>
                        <tr x-show="claims.length > 0 && filteredClaims.length === 0">
                            <td colspan="8" class="py-10 text-center text-gray-400 font-semibold">
                                No claims found matching your search or filters. Click <button type="button" @click="resetFilters()" class="text-blue-600 underline font-bold cursor-pointer hover:text-blue-700">Reset Filters</button> to view all claims.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            {{-- ── PAGINATION FOOTER ── --}}
            <div class="flex flex-col sm:flex-row items-center justify-between gap-3 pt-4 border-t border-gray-100 text-xs">
                <div class="flex flex-wrap items-center gap-3 text-gray-500 font-medium">
                    <span x-show="filteredClaims.length > 0"
                          x-text="'Showing ' + startIndex + ' to ' + endIndex + ' of ' + filteredClaims.length + ' claims' + (claims.length !== filteredClaims.length ? ' (filtered from ' + claims.length + ' total)' : '')"></span>
                    <span x-show="filteredClaims.length === 0" class="text-gray-400 font-semibold">
                        Showing 0 of 0 claims
                    </span>

                    {{-- Rows per page selector --}}
                    <div class="max-md:hidden flex items-center gap-1.5 pl-3 border-l border-gray-200">
                        <span class="text-gray-400 text-[11px]">Show</span>
                        <select x-model.number="perPage" @change="currentPage = 1" class="bg-gray-50 border border-gray-200/80 rounded-xl px-2.5 py-1 text-xs font-bold text-gray-700 outline-none cursor-pointer">
                            <option value="10">10 rows</option>
                            <option value="25">25 rows</option>
                            <option value="50">50 rows</option>
                            <option value="100">100 rows</option>
                        </select>
                    </div>
                </div>

                {{-- Functional Pagination Controls --}}
                <div class="flex items-center gap-1" x-show="totalPages > 1">
                    <button type="button" @click="goToPage(currentPage - 1)" :disabled="currentPage === 1"
                            class="px-2.5 py-1 rounded-lg bg-gray-100 hover:bg-gray-200 disabled:opacity-40 disabled:cursor-not-allowed text-gray-600 font-bold transition-colors cursor-pointer" title="Previous Page">
                        ‹
                    </button>
                    <template x-for="p in totalPages" :key="p">
                        <button type="button" @click="goToPage(p)"
                                :class="currentPage === p ? 'bg-blue-600 text-white font-black shadow-2xs' : 'bg-gray-100 hover:bg-gray-200 text-gray-600 font-bold'"
                                class="px-2.5 py-1 rounded-lg text-xs transition-colors cursor-pointer"
                                x-text="p">
                        </button>
                    </template>
                    <button type="button" @click="goToPage(currentPage + 1)" :disabled="currentPage === totalPages"
                            class="px-2.5 py-1 rounded-lg bg-gray-100 hover:bg-gray-200 disabled:opacity-40 disabled:cursor-not-allowed text-gray-600 font-bold transition-colors cursor-pointer" title="Next Page">
                        ›
                    </button>
                </div>
            </div>
        </div>

        {{-- ── 4. SUBMIT CLAIM MODAL ── --}}
        <div x-show="showClaimModal"
             x-cloak
             class="fixed inset-0 z-50 overflow-y-auto bg-gray-900/60 backdrop-blur-xs flex items-center justify-center p-4">

            <div @click.away="if (!showSignatureModal && !showBankModal) showClaimModal = false"
                 class="bg-white rounded-3xl shadow-2xl border border-gray-100 w-full max-w-xl p-6 sm:p-7 space-y-6 my-auto max-h-[90vh] overflow-y-auto transform transition-all">

                {{-- Modal Header --}}
                <div class="flex items-center justify-between border-b border-gray-100 pb-4">
                    <div>
                        <span class="text-[10px] font-black uppercase text-blue-600 tracking-wider">Teacher Claim Form</span>
                        <h3 class="font-heading font-black text-xl text-gray-900">Submit Class Fee Claim</h3>
                    </div>
                    <button type="button" @click="showClaimModal = false" class="text-gray-400 hover:text-gray-600 font-bold text-xl cursor-pointer">✕</button>
                </div>

                {{-- Form --}}
                <form action="{{ route('teacher.claims.store') }}"
                      method="POST"
                      enctype="multipart/form-data"
                      x-ref="claimForm"
                      class="space-y-4">
                    @csrf

                    {{-- Completed class (the only way to claim, 8 Dec 2026) --}}
                    <div class="space-y-1">
                        <label class="block text-xs font-bold text-gray-700">Completed Class <span class="text-rose-500">*</span></label>
                        <select name="live_class_id"
                                required
                                x-model="selectedLiveClassId"
                                class="w-full bg-gray-50 border border-gray-200 rounded-2xl px-4 py-2.5 text-xs font-medium outline-none focus:ring-2 focus:ring-blue-500 cursor-pointer">
                            <option value="">Choose a completed class...</option>
                            <template x-for="cls in completedClasses" :key="cls.id">
                                <option :value="cls.id"
                                        :disabled="claimedIds.includes(cls.id)"
                                        x-text="`${cls.title} — ${classSubject(cls)} (${cls.scheduled_at ? cls.scheduled_at.split('T')[0] : ''})${claimedIds.includes(cls.id) ? ' [Already Claimed]' : ''}`">
                                </option>
                            </template>
                        </select>
                        <p class="text-[10px] text-gray-400" x-show="completedClasses.length">Only classes you taught that have already finished are listed. A class can be claimed once.</p>
                        <p class="text-[11px] text-amber-700 font-semibold" x-show="!completedClasses.length">You have no completed classes to claim yet. A class appears here after it ends.</p>
                    </div>

                    {{-- Details come from the class itself and cannot be edited --}}
                    <template x-if="selectedClass">
                        <div class="grid grid-cols-2 gap-3 p-3.5 bg-gray-50 rounded-2xl border border-gray-100 text-xs">
                            <div>
                                <span class="text-[10px] font-extrabold text-gray-400 uppercase block">Subject</span>
                                <span class="font-bold text-gray-900" x-text="classSubject(selectedClass)"></span>
                            </div>
                            <div>
                                <span class="text-[10px] font-extrabold text-gray-400 uppercase block">Class</span>
                                <span class="font-bold text-gray-900" x-text="selectedClass.title || 'Live Class Session'"></span>
                            </div>
                            <div>
                                <span class="text-[10px] font-extrabold text-gray-400 uppercase block">Date &amp; Time</span>
                                <span class="font-bold text-gray-900" x-text="classDate(selectedClass)"></span>
                            </div>
                            <div>
                                <span class="text-[10px] font-extrabold text-gray-400 uppercase block">Duration</span>
                                <span class="font-bold text-gray-900" x-text="(selectedClass.duration_minutes || 60) + ' minutes'"></span>
                            </div>
                        </div>
                    </template>

                    {{-- Fixed fee per completed class --}}
                    <div class="p-3.5 bg-blue-50/70 border border-blue-100 rounded-2xl flex items-center justify-between gap-3 text-xs">
                        <div>
                            <span class="font-extrabold text-blue-900 block">Class Fee</span>
                            <span class="text-[11px] text-blue-700 font-medium">Fixed rate per completed class</span>
                        </div>
                        <span class="text-lg font-black text-blue-700 font-mono">RM {{ number_format($ratePerClass, 2) }}</span>
                    </div>

                    {{-- Teacher Notes / Summary --}}
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1">Session Summary &amp; Attendance Notes <span class="text-gray-400 font-normal">(Optional)</span></label>
                        <textarea name="teacher_notes"
                                  rows="2"
                                  placeholder="e.g. Completed Chapter 3 syllabus; 15 students attended online via Zoom."
                                  class="w-full bg-gray-50 border border-gray-200 rounded-2xl p-3 text-xs outline-none focus:ring-2 focus:ring-blue-500 font-medium"></textarea>
                    </div>

                    {{-- Payout Destination Notice --}}
                    <div class="pt-3 border-t border-gray-100">
                        @if(!empty($teacher->bank_name) && !empty($teacher->bank_account_number))
                            <div class="p-3.5 bg-gray-50/80 rounded-2xl border border-gray-200/80 flex items-start justify-between gap-3 text-xs">
                                <div class="space-y-0.5">
                                    <div class="flex items-center gap-2">
                                        <span class="text-[10px] font-extrabold uppercase text-gray-500 tracking-wider">Payout Destination Account</span>
                                        <span class="px-2 py-0.5 rounded-full text-[9px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">On File</span>
                                    </div>
                                    <div class="font-extrabold text-gray-900">
                                        {{ $teacher->bank_name }} &bull; <span class="font-mono text-gray-800">{{ $teacher->bank_account_number }}</span>
                                    </div>
                                    <div class="text-[11px] text-gray-500 font-medium">
                                        Account Holder: {{ $teacher->bank_account_holder ?: ($teacher->user->name ?? 'Teacher') }}
                                    </div>
                                </div>
                                <button type="button" @click="showBankModal = true"
                                   class="shrink-0 text-[11px] font-bold text-blue-600 hover:text-blue-800 underline mt-0.5 cursor-pointer">
                                    Update Bank Details
                                </button>
                            </div>
                        @else
                            <div class="p-3.5 bg-amber-50 rounded-2xl border border-amber-200 text-amber-900 flex items-start justify-between gap-3 text-xs">
                                <div>
                                    <span class="font-extrabold block text-amber-950">Bank Account Details Required</span>
                                    <span class="text-[11px] text-amber-800 block mt-0.5">Please set up your bank details so approved claims can be disbursed directly to your account.</span>
                                </div>
                                <button type="button" @click="showBankModal = true"
                                   class="shrink-0 px-3 py-1.5 bg-amber-600 hover:bg-amber-700 text-white font-bold rounded-xl text-xs transition-colors shadow-2xs cursor-pointer">
                                    Set Up Bank Details
                                </button>
                            </div>
                        @endif
                    </div>

                    {{-- Proof Attachment (Optional) --}}
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1">Supporting Document / Screenshot (Optional)</label>
                        <input type="file"
                               name="proof_attachment"
                               accept=".jpg,.jpeg,.png,.pdf"
                               class="w-full bg-gray-50 border border-gray-200 rounded-xl p-2 text-xs outline-none file:mr-3 file:py-1 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-blue-50 file:text-blue-700 cursor-pointer">
                        <p class="text-[10px] text-gray-400 mt-0.5">Upload attendance sheet or Zoom/Meet completion screenshot (JPG, PNG, PDF up to 10MB).</p>
                    </div>

                    {{-- Declaration & digital signature (14 Dec 2026): drawn once, reused on every claim --}}
                    <div class="pt-3 border-t border-gray-100 space-y-2.5">
                        <span class="text-[10px] font-extrabold uppercase text-gray-500 tracking-wider block">Declaration &amp; Signature</span>
                        <p class="text-[11px] text-gray-600 leading-relaxed bg-gray-50 border border-gray-200 rounded-2xl p-3">{{ $declaration }}</p>

                        <div class="flex items-center justify-between gap-3 p-3 rounded-2xl border"
                             :class="hasSignature ? 'bg-white border-gray-200' : 'bg-amber-50 border-amber-200'">
                            <template x-if="hasSignature">
                                <img :src="signatureUrl" alt="Your saved signature" class="h-14 max-w-[60%] object-contain">
                            </template>
                            <template x-if="!hasSignature">
                                <span class="text-[11px] text-amber-900 font-medium">Draw your signature once. It is saved and used to sign your claims.</span>
                            </template>
                            <button type="button" @click="showSignatureModal = true"
                                    class="shrink-0 px-3 py-1.5 rounded-xl text-xs font-bold transition-colors cursor-pointer"
                                    :class="hasSignature ? 'text-blue-600 hover:text-blue-800 underline' : 'bg-amber-600 hover:bg-amber-700 text-white shadow-2xs'"
                                    x-text="hasSignature ? 'Redraw Signature' : 'Draw Signature'"></button>
                        </div>

                        <label class="flex items-start gap-2.5 cursor-pointer select-none">
                            <input type="checkbox" name="declaration" value="1" x-model="declared"
                                   class="mt-0.5 w-4 h-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500 cursor-pointer">
                            <span class="text-xs text-gray-800 font-semibold">I agree to the declaration above and sign this claim.</span>
                        </label>
                    </div>

                    {{-- Buttons --}}
                    <div class="flex items-center justify-end gap-3 pt-4 border-t border-gray-100">
                        <button type="button"
                                @click="showClaimModal = false"
                                class="py-2.5 px-5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl text-xs font-bold transition-colors cursor-pointer">
                            Cancel
                        </button>
                        <button type="submit"
                                :disabled="!hasBank || !selectedLiveClassId || !hasSignature || !declared"
                                :title="!hasBank ? 'Set up your bank details first' : (!selectedLiveClassId ? 'Choose a completed class' : (!hasSignature ? 'Draw your signature first' : (!declared ? 'Tick the declaration to sign' : '')))"
                                class="py-2.5 px-6 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-extrabold transition-colors shadow-sm hover:shadow-md cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:bg-blue-600">
                            Submit RM {{ number_format($ratePerClass, 2) }} Claim
                        </button>
                    </div>

                </form>

            </div>
        </div>

        {{-- ── 5. VIEW CLAIM DETAILS MODAL ── --}}
        <div x-show="showDetailModal"
             x-cloak
             class="fixed inset-0 z-50 overflow-y-auto bg-gray-900/60 backdrop-blur-xs flex items-center justify-center p-4">

            <div @click.away="showDetailModal = false"
                 class="bg-white rounded-3xl shadow-2xl border border-gray-100 w-full max-w-lg p-6 sm:p-7 space-y-5 my-auto max-h-[90vh] overflow-y-auto transform transition-all">

                <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                    <div>
                        <span class="text-[10px] font-black uppercase text-gray-400 tracking-wider">Claim Details</span>
                        <h3 class="font-heading font-black text-lg text-gray-900" x-text="activeClaim?.claim_number"></h3>
                    </div>
                    <button type="button" @click="showDetailModal = false" class="text-gray-400 hover:text-gray-600 font-bold text-xl cursor-pointer">✕</button>
                </div>

                <div class="space-y-4 text-xs">
                    <div class="grid grid-cols-2 gap-3 p-3.5 bg-gray-50 rounded-2xl border border-gray-100">
                        <div>
                            <span class="text-[10px] font-extrabold text-gray-400 uppercase block">Subject</span>
                            <span class="font-bold text-gray-900 text-sm" x-text="activeClaim?.subject_name"></span>
                        </div>
                        <div>
                            <span class="text-[10px] font-extrabold text-gray-400 uppercase block">Fee Amount</span>
                            <span class="font-black text-blue-700 text-base" x-text="`RM ${Number(activeClaim?.amount || 0).toFixed(2)}`"></span>
                        </div>
                        <div>
                            <span class="text-[10px] font-extrabold text-gray-400 uppercase block">Class Date</span>
                            <span class="font-bold text-gray-900" x-text="activeClaim?.class_date"></span>
                        </div>
                        <div>
                            <span class="text-[10px] font-extrabold text-gray-400 uppercase block">Duration</span>
                            <span class="font-bold text-gray-900" x-text="`${activeClaim?.duration_minutes || 60} Minutes`"></span>
                        </div>
                    </div>

                    <div>
                        <span class="text-[10px] font-extrabold text-gray-400 uppercase block mb-1">Class Title</span>
                        <p class="font-bold text-gray-900 bg-white p-3 rounded-xl border border-gray-200" x-text="activeClaim?.class_title"></p>
                    </div>

                    <div x-show="activeClaim?.teacher_notes">
                        <span class="text-[10px] font-extrabold text-gray-400 uppercase block mb-1">Teacher Session Notes</span>
                        <p class="text-gray-700 bg-gray-50 p-3 rounded-xl border border-gray-100" x-text="activeClaim?.teacher_notes"></p>
                    </div>

                    {{-- Digital signature --}}
                    <div class="text-[11px] font-medium px-1"
                         :class="activeClaim?.signed_at ? 'text-emerald-700' : 'text-gray-400'"
                         x-text="activeClaim?.signed_at ? `Digitally signed on ${activeClaim.signed_at}` : 'Not digitally signed (submitted before signatures were introduced)'"></div>

                    {{-- Bank Details --}}
                    <div class="p-3.5 bg-gray-50 rounded-2xl border border-gray-100 space-y-1">
                        <span class="text-[10px] font-extrabold text-gray-400 uppercase block">Payout Destination Account</span>
                        <div class="flex items-center justify-between font-bold text-gray-900">
                            <span x-text="activeClaim?.bank_name"></span>
                            <span class="font-mono" x-text="activeClaim?.bank_account_number"></span>
                        </div>
                        <div class="text-[11px] text-gray-500 font-medium" x-text="`Holder: ${activeClaim?.bank_account_holder || '-'}`"></div>
                    </div>

                    {{-- Status Card --}}
                    <div class="p-3.5 rounded-2xl border"
                         :class="{
                             'bg-amber-50 border-amber-200 text-amber-900': activeClaim?.status === 'pending',
                             'bg-blue-50 border-blue-200 text-blue-900': activeClaim?.status === 'approved',
                             'bg-emerald-50 border-emerald-200 text-emerald-900': activeClaim?.status === 'paid',
                             'bg-rose-50 border-rose-200 text-rose-900': activeClaim?.status === 'rejected'
                         }">
                        <div class="flex items-center justify-between mb-1">
                            <span class="font-black uppercase text-[10px] tracking-wider">Current Status</span>
                            <span class="font-black uppercase text-xs" x-text="activeClaim?.status"></span>
                        </div>
                        <div x-show="activeClaim?.status === 'paid'" class="text-[11px] font-medium space-y-0.5">
                            <div>Payment Method: <span class="font-bold" x-text="activeClaim?.payment_method || 'Bank Transfer'"></span></div>
                            <div>Transaction Ref: <span class="font-mono font-bold" x-text="activeClaim?.payment_reference || '-'"></span></div>
                            <div class="text-[10px] text-gray-500" x-text="`Paid on: ${activeClaim?.paid_at || '-'}`"></div>
                            <a x-show="activeClaim?.payment_proof_url" :href="activeClaim?.payment_proof_url" target="_blank" rel="noopener" class="inline-block pt-1 font-bold underline">View Payment Proof</a>
                        </div>
                        <div x-show="activeClaim?.status === 'rejected'" class="text-[11px] font-medium">
                            <span>Reason for Rejection: </span>
                            <span class="font-bold text-rose-800" x-text="activeClaim?.admin_notes || 'No reason specified'"></span>
                        </div>
                        <div x-show="activeClaim?.status === 'approved'" class="text-[11px] font-medium">
                            Authorized by admin. Awaiting payout processing.
                        </div>
                        <div x-show="activeClaim?.status === 'pending'" class="text-[11px] font-medium">
                            Submission received and queued for admin authorization.
                        </div>
                    </div>
                </div>

                <div class="flex justify-end pt-3 border-t border-gray-100">
                    <button type="button" @click="showDetailModal = false" class="py-2 px-5 bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold rounded-xl text-xs transition-colors cursor-pointer">
                        Close
                    </button>
                </div>

            </div>
        </div>

        {{-- ── 6a. SIGNATURE PAD MODAL: draw once, saved privately, reused on every claim ── --}}
        <div x-show="showSignatureModal"
             x-cloak
             class="fixed inset-0 z-50 overflow-y-auto bg-gray-900/60 backdrop-blur-xs flex items-center justify-center p-4">
            <div x-data="{
                    ctx: null, drawing: false, inked: false, saving: false, error: '',
                    setup() {
                        const c = this.$refs.pad;
                        const ratio = Math.max(window.devicePixelRatio || 1, 1);
                        const rect = c.getBoundingClientRect();
                        c.width = Math.round(rect.width * ratio);
                        c.height = Math.round(rect.height * ratio);
                        this.ctx = c.getContext('2d');
                        this.ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
                        this.ctx.lineWidth = 2.4;
                        this.ctx.lineCap = 'round';
                        this.ctx.lineJoin = 'round';
                        this.ctx.strokeStyle = '#0f172a';
                        this.inked = false;
                        this.error = '';
                    },
                    point(e) {
                        const r = this.$refs.pad.getBoundingClientRect();
                        return { x: e.clientX - r.left, y: e.clientY - r.top };
                    },
                    start(e) {
                        this.drawing = true;
                        this.$refs.pad.setPointerCapture(e.pointerId);
                        const p = this.point(e);
                        this.ctx.beginPath();
                        this.ctx.moveTo(p.x, p.y);
                    },
                    move(e) {
                        if (!this.drawing) return;
                        const p = this.point(e);
                        this.ctx.lineTo(p.x, p.y);
                        this.ctx.stroke();
                        this.inked = true;
                    },
                    end() { this.drawing = false; },
                    clear() {
                        const c = this.$refs.pad;
                        this.ctx.save();
                        this.ctx.setTransform(1, 0, 0, 1, 0, 0);
                        this.ctx.clearRect(0, 0, c.width, c.height);
                        this.ctx.restore();
                        this.inked = false;
                        this.error = '';
                    },
                    async save() {
                        if (!this.inked) { this.error = 'Please draw your signature first.'; return; }
                        this.saving = true;
                        this.error = '';
                        try {
                            const res = await fetch(@js(route('teacher.claims.signature')), {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) },
                                body: JSON.stringify({ signature: this.$refs.pad.toDataURL('image/png') }),
                            });
                            const data = await res.json().catch(() => ({}));
                            if (!res.ok) {
                                this.error = data?.errors?.signature?.[0] || data?.message || 'Could not save the signature. Please try again.';
                                return;
                            }
                            this.signatureUrl = data.signature;
                            this.hasSignature = true;
                            this.showSignatureModal = false;
                        } catch (e) {
                            this.error = 'Could not save the signature. Check your connection and try again.';
                        } finally {
                            this.saving = false;
                        }
                    }
                 }"
                 x-effect="if (showSignatureModal) $nextTick(() => setup())"
                 class="bg-white rounded-3xl shadow-2xl border border-gray-100 w-full max-w-md p-6 space-y-4 my-auto">

                <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                    <div>
                        <span class="text-[10px] font-black uppercase text-blue-600 tracking-wider">Digital Signature</span>
                        <h3 class="font-heading font-black text-lg text-gray-900">Draw Your Signature</h3>
                    </div>
                    <button type="button" @click="showSignatureModal = false" class="text-gray-400 hover:text-gray-600 font-bold text-xl cursor-pointer">✕</button>
                </div>

                <p class="text-[11px] text-gray-500">Sign inside the box with your finger, stylus or mouse. It is kept privately and appears on your claims and monthly claim form.</p>

                <div class="relative rounded-2xl border-2 border-dashed border-gray-300 bg-gray-50">
                    <canvas x-ref="pad"
                            @pointerdown.prevent="start($event)"
                            @pointermove.prevent="move($event)"
                            @pointerup="end()" @pointercancel="end()" @pointerleave="end()"
                            class="block w-full h-44 touch-none cursor-crosshair rounded-2xl"></canvas>
                    <div class="pointer-events-none absolute left-6 right-6 bottom-9 border-b border-gray-300"></div>
                    <span class="pointer-events-none absolute left-6 bottom-3 text-[10px] text-gray-400">Sign above the line</span>
                </div>

                <p x-show="error" x-text="error" class="text-[11px] font-semibold text-rose-600"></p>

                <div class="flex items-center justify-between gap-2 pt-3 border-t border-gray-100">
                    <button type="button" @click="clear()" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold rounded-xl text-xs transition-colors cursor-pointer">Clear</button>
                    <div class="flex items-center gap-2">
                        <button type="button" @click="showSignatureModal = false" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold rounded-xl text-xs transition-colors cursor-pointer">Cancel</button>
                        <button type="button" @click="save()" :disabled="saving"
                                class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-xl text-xs transition-colors shadow-2xs cursor-pointer disabled:opacity-60"
                                x-text="saving ? 'Saving…' : 'Save Signature'"></button>
                    </div>
                </div>
            </div>
        </div>

        {{-- ── 6. BANK DETAILS MODAL (scoped to this claims feature; no general profile page exists yet) ── --}}
        <div x-show="showBankModal"
             x-cloak
             class="fixed inset-0 z-50 overflow-y-auto bg-gray-900/60 backdrop-blur-xs flex items-center justify-center p-4">

            <div @click.away="showBankModal = false"
                 class="bg-white rounded-3xl shadow-2xl border border-gray-100 w-full max-w-md p-6 space-y-4 my-auto max-h-[90vh] overflow-y-auto transform transition-all">

                <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                    <div>
                        <span class="text-[10px] font-black uppercase text-blue-600 tracking-wider">Payout Setup</span>
                        <h3 class="font-heading font-black text-lg text-gray-900">Bank Account Details</h3>
                    </div>
                    <button type="button" @click="showBankModal = false" class="text-gray-400 hover:text-gray-600 font-bold text-xl cursor-pointer">✕</button>
                </div>

                <form action="{{ route('teacher.claims.bank-details') }}" method="POST" class="space-y-3.5">
                    @csrf
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1">Bank Name <span class="text-rose-500">*</span></label>
                        <input type="text" name="bank_name" required value="{{ old('bank_name', $teacher->bank_name) }}"
                               placeholder="e.g. Maybank, CIMB Bank"
                               class="w-full bg-gray-50 border border-gray-200 rounded-2xl px-3.5 py-2.5 text-xs outline-none focus:ring-2 focus:ring-blue-500 font-medium">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1">Account Number <span class="text-rose-500">*</span></label>
                        <input type="text" name="bank_account_number" required inputmode="numeric"
                               pattern="[0-9 -]{6,30}" title="6 to 20 digits (spaces and dashes are fine)"
                               value="{{ old('bank_account_number', $teacher->bank_account_number) }}"
                               placeholder="e.g. 1234567890"
                               class="w-full bg-gray-50 border border-gray-200 rounded-2xl px-3.5 py-2.5 text-xs outline-none focus:ring-2 focus:ring-blue-500 font-medium font-mono">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1">Account Holder Name <span class="text-rose-500">*</span></label>
                        <input type="text" name="bank_account_holder" required value="{{ old('bank_account_holder', $teacher->bank_account_holder ?: ($teacher->user->name ?? '')) }}"
                               placeholder="Name as it appears at the bank"
                               class="w-full bg-gray-50 border border-gray-200 rounded-2xl px-3.5 py-2.5 text-xs outline-none focus:ring-2 focus:ring-blue-500 font-medium">
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-gray-100">
                        <button type="button" @click="showBankModal = false" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold rounded-xl text-xs transition-colors cursor-pointer">
                            Cancel
                        </button>
                        <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-xl text-xs transition-colors shadow-2xs cursor-pointer">
                            Save Bank Details
                        </button>
                    </div>
                </form>
            </div>
        </div>

    </div>
</x-teacher-layout>
