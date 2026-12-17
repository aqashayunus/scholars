<x-teacher-layout>
    <x-slot name="title">Students - Teacher Portal</x-slot>

    <div x-data="{ 
        tab: 'all',
        searchQuery: '',
        selectedForm: 'all',
        selectedSubject: 'all',
        selectedStatus: 'all',
        selectedStudent: null,
        students: {{ \Illuminate\Support\Js::from($mappedStudents) }},
        get filteredStudents() {
            return this.students.filter(s => {
                const matchesTab = this.tab === 'all' || 
                                   (this.tab === 'attention' && s.category === 'attention') ||
                                   (this.tab === 'catchup' && s.catchup !== 'None') ||
                                   (this.tab === 'intervention' && s.category === 'intervention') ||
                                   (this.tab === 'good' && s.category === 'good');

                const matchesQuery = !this.searchQuery || 
                                     s.name.toLowerCase().includes(this.searchQuery.toLowerCase()) || 
                                     s.id.toLowerCase().includes(this.searchQuery.toLowerCase());

                const matchesCourse = s.courses.some(c => (this.selectedForm === 'all' || c.level === this.selectedForm) &&
                                                          (this.selectedSubject === 'all' || c.subject === this.selectedSubject));
                const matchesStatus = this.selectedStatus === 'all' || s.status === this.selectedStatus;

                return matchesTab && matchesQuery && matchesCourse && matchesStatus;
            });
        },
        resetFilters() {
            this.searchQuery = '';
            this.selectedForm = 'all';
            this.selectedSubject = 'all';
            this.selectedStatus = 'all';
            this.tab = 'all';
        },
        courseOptions(key) {
            return [...new Set(this.students.flatMap(s => s.courses.map(c => c[key])))].sort();
        },
        courseText(student, key) {
            return [...new Set((student?.courses ?? []).map(c => c[key]))].join(', ');
        },
        exportCsv() {
            const rows = [['Student', 'ID', 'Year / Form', 'Subject', 'Attendance %', 'Progress %', 'Pending Tasks', 'Latest Assessment', 'Status']]
                .concat(this.filteredStudents.map(s => [s.name, s.id, this.courseText(s, 'level'), this.courseText(s, 'subject'), s.attendance_text, s.progress ?? s.progress_text, parseInt(s.pendingTasks), s.latestAssessment, s.status]));
            // A leading = + - or @ would run as a formula in Excel.
            const cell = v => '&quot;' + String(v).replace(/^[=+\-@]/, '\'$&').replaceAll('&quot;', '&quot;&quot;') + '&quot;';
            const link = document.createElement('a');
            link.href = URL.createObjectURL(new Blob(['\ufeff' + rows.map(r => r.map(cell).join(',')).join('\r\n')], { type: 'text/csv' }));
            link.download = 'students.csv';
            link.click();
            URL.revokeObjectURL(link.href);
        }
    }" class="space-y-6">

        {{-- ── HEADER SECTION ── --}}
        <div class="max-md:hidden bg-white rounded-3xl p-6 border border-gray-100 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h1 class="font-heading font-black text-2xl text-gray-900">Students</h1>
                <p class="text-xs text-gray-500 font-medium mt-0.5">View and monitor students across all the classes you teach.</p>
            </div>

            <button type="button" @click="exportCsv()" class="py-2.5 px-4 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-2xl text-xs font-extrabold shadow-2xs transition-colors cursor-pointer shrink-0 inline-flex items-center gap-1.5">
                <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                <span>Export</span>
            </button>
        </div>

        {{-- ── 1. TOP 3 KPI SUMMARY CARDS ── --}}
        <div class="m-stats grid grid-cols-1 sm:grid-cols-3 gap-4">
            
            {{-- Total Students --}}
            <div class="bg-white rounded-3xl p-5 border border-gray-100 shadow-sm flex items-center gap-4 hover:shadow-md transition-all">
                <div class="w-12 h-12 rounded-2xl bg-blue-600 text-white flex items-center justify-center shrink-0 shadow-md shadow-blue-500/20">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                </div>
                <div>
                    <p class="text-2xl font-black text-gray-900" x-text="students.length"></p>
                    <p class="text-xs font-bold text-gray-400">Total Students</p>
                    <p class="text-[11px] text-gray-500 font-medium">Across all classes</p>
                </div>
            </div>

            {{-- Need Attention --}}
            <div class="bg-amber-50/40 rounded-3xl p-5 border border-amber-200/70 shadow-sm flex items-center gap-4 hover:shadow-md transition-all">
                <div class="w-12 h-12 rounded-2xl bg-amber-500 text-white flex items-center justify-center shrink-0 shadow-md shadow-amber-500/20">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                </div>
                <div>
                    <p class="text-2xl font-black text-amber-900" x-text="students.filter(s => s.category === 'attention').length"></p>
                    <p class="text-xs font-bold text-amber-800/80">Need Attention</p>
                    <p class="text-[11px] text-amber-700 font-medium">Require your action</p>
                </div>
            </div>

            {{-- Intervention Active --}}
            <div class="bg-white rounded-3xl p-5 border border-gray-100 shadow-sm flex items-center gap-4 hover:shadow-md transition-all">
                <div class="w-12 h-12 rounded-2xl bg-emerald-500 text-white flex items-center justify-center shrink-0 shadow-md shadow-emerald-500/20">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
                <div>
                    <p class="text-2xl font-black text-emerald-600" x-text="students.filter(s => s.category === 'intervention').length"></p>
                    <p class="text-xs font-bold text-gray-400">Intervention Active</p>
                    <p class="text-[11px] text-gray-500 font-medium">Students under support</p>
                </div>
            </div>
        </div>

        {{-- ── 2. SEARCH & MULTI-DROPDOWN FILTER BAR ── --}}
        <div class="m-plain bg-white rounded-3xl p-5 border border-gray-100 shadow-sm space-y-4">
            <div class="m-filters flex flex-col xl:flex-row items-stretch xl:items-center gap-3">
                {{-- Search Bar --}}
                <div class="m-search relative flex-1 min-w-[220px]">
                    <input type="text" x-model="searchQuery" placeholder="Search student by name or ID..." class="w-full bg-gray-50 border border-gray-200/80 rounded-2xl pl-9 pr-4 py-2.5 text-xs outline-none focus:ring-2 focus:ring-blue-500">
                    <svg class="w-4 h-4 text-gray-400 absolute left-3 top-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </div>

                <x-mobile-filter-button active="selectedForm !== 'all' || selectedSubject !== 'all' || selectedStatus !== 'all'" />

                {{-- Filter Dropdowns & Reset Button --}}
                <div class="grid grid-cols-2 sm:grid-cols-3 xl:flex xl:items-center gap-2.5">
                    {{-- Form Dropdown --}}
                    <div class="w-full xl:w-auto xl:min-w-[135px]">
                        <select x-model="selectedForm" class="w-full bg-gray-50 border border-gray-200/80 rounded-2xl pl-3.5 pr-9 py-2.5 text-xs font-bold text-gray-700 outline-none cursor-pointer">
                            <option value="all">Year / Form: All</option>
                            <template x-for="level in courseOptions('level')" :key="level">
                                <option :value="level" x-text="level"></option>
                            </template>
                        </select>
                    </div>

                    {{-- Subject Dropdown --}}
                    <div class="w-full xl:w-auto xl:min-w-[155px]">
                        <select x-model="selectedSubject" class="w-full bg-gray-50 border border-gray-200/80 rounded-2xl pl-3.5 pr-9 py-2.5 text-xs font-bold text-gray-700 outline-none cursor-pointer">
                            <option value="all">Subject: All Subjects</option>
                            <template x-for="subject in courseOptions('subject')" :key="subject">
                                <option :value="subject" x-text="subject"></option>
                            </template>
                        </select>
                    </div>

                    {{-- Status Dropdown --}}
                    <div class="w-full xl:w-auto xl:min-w-[155px]">
                        <select x-model="selectedStatus" class="w-full bg-gray-50 border border-gray-200/80 rounded-2xl pl-3.5 pr-9 py-2.5 text-xs font-bold text-gray-700 outline-none cursor-pointer">
                            <option value="all">Status: All Status</option>
                            <option value="Needs Attention">Needs Attention</option>
                            <option value="Good">Good</option>
                            <option value="Intervention">Intervention</option>
                        </select>
                    </div>

                    {{-- Reset --}}
                    <button @click="resetFilters()" class="col-span-2 sm:col-span-3 xl:col-auto py-2.5 px-3.5 bg-gray-100 hover:bg-gray-200 text-gray-700 font-extrabold text-xs rounded-2xl transition-colors cursor-pointer shrink-0 inline-flex items-center justify-center gap-1">
                        <svg class="w-3.5 h-3.5 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                        <span>Reset</span>
                    </button>
                </div>
            </div>

            {{-- 5 Sub-Tabs Filter Bar --}}
            <div class="m-chips tab-scroll flex flex-wrap gap-4 text-xs font-extrabold border-t border-gray-100 pt-4">
                <button @click="tab = 'all'" :class="tab === 'all' ? 'text-blue-600 border-b-2 border-blue-600 pb-2 -mb-4' : 'text-gray-500 hover:text-gray-900 pb-2'" class="transition-colors cursor-pointer">
                    <span x-text="'All Students (' + students.length + ')'"></span>
                </button>
                <button @click="tab = 'attention'" :class="tab === 'attention' ? 'text-blue-600 border-b-2 border-blue-600 pb-2 -mb-4' : 'text-gray-500 hover:text-gray-900 pb-2'" class="transition-colors cursor-pointer">
                    <span x-text="'Needs Attention (' + students.filter(s => s.category === 'attention').length + ')'"></span>
                </button>
                <button @click="tab = 'catchup'" :class="tab === 'catchup' ? 'text-blue-600 border-b-2 border-blue-600 pb-2 -mb-4' : 'text-gray-500 hover:text-gray-900 pb-2'" class="transition-colors cursor-pointer">
                    <span x-text="'Catch-Up Pending (' + students.filter(s => s.catchup !== 'None').length + ')'"></span>
                </button>
                <button @click="tab = 'intervention'" :class="tab === 'intervention' ? 'text-blue-600 border-b-2 border-blue-600 pb-2 -mb-4' : 'text-gray-500 hover:text-gray-900 pb-2'" class="transition-colors cursor-pointer">
                    <span x-text="'Intervention (' + students.filter(s => s.category === 'intervention').length + ')'"></span>
                </button>
                <button @click="tab = 'good'" :class="tab === 'good' ? 'text-blue-600 border-b-2 border-blue-600 pb-2 -mb-4' : 'text-gray-500 hover:text-gray-900 pb-2'" class="transition-colors cursor-pointer">
                    <span x-text="'Good Progress (' + students.filter(s => s.category === 'good').length + ')'"></span>
                </button>
            </div>
        </div>

        {{-- ── 3. STUDENT ROSTER TABLE ── --}}
        <div class="m-plain bg-white rounded-3xl p-6 border border-gray-100 shadow-sm space-y-4">
            {{-- Phone list --}}
            <div class="m-only">
                <div class="m-list" x-show="filteredStudents.length > 0">
                    <template x-for="st in filteredStudents" :key="st.id">
                        <button type="button" class="m-row" @click.stop="selectedStudent = st">
                            <span class="m-avatar" x-text="st.initials"></span>
                            <span class="m-row-body">
                                <span class="m-row-title" x-text="st.name"></span>
                                <span class="m-row-sub" x-text="st.courses.length > 1 ? st.courses.length + ' subjects' : courseText(st, 'subject')"></span>
                                <span class="m-row-sub" x-text="st.attendance === null ? st.attendance_text : 'Attendance ' + st.attendance_text"></span>
                            </span>
                            <span class="m-pill" :class="{ 'm-pill--warn': st.status === 'Needs Attention', 'm-pill--good': st.status === 'Good', 'm-pill--bad': st.status === 'Intervention' }" x-text="st.status === 'Needs Attention' ? 'Attention' : st.status"></span>
                        </button>
                    </template>
                </div>
                <div class="m-list m-empty" x-show="filteredStudents.length === 0" x-cloak>No students match your search.</div>
            </div>

            <div class="max-md:hidden overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="border-b border-gray-200 text-gray-400 uppercase font-black">
                            <th class="py-3 px-4">Student</th>
                            <th class="py-3 px-4">Class</th>
                            <th class="py-3 px-4">Attendance</th>
                            <th class="py-3 px-4">Progress</th>
                            <th class="py-3 px-4">Pending Tasks</th>
                            <th class="py-3 px-4">Latest Assessment</th>
                            <th class="py-3 px-4">Status</th>
                            <th class="py-3 px-4 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 font-medium">
                        <template x-for="st in filteredStudents" :key="st.id">
                            <tr @click="selectedStudent = st" class="hover:bg-gray-50/80 cursor-pointer transition-colors">
                                <td class="py-3.5 px-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-8 h-8 rounded-full bg-blue-900 text-white font-black text-xs flex items-center justify-center shrink-0">
                                            <span x-text="st.name.split(' ').map(n=>n[0]).join('')"></span>
                                        </div>
                                        <div>
                                            <h5 class="font-extrabold text-gray-900" x-text="st.name"></h5>
                                            <p class="text-[10px] text-gray-400" x-text="'ID: ' + st.id"></p>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3.5 px-4">
                                    <p class="font-bold text-gray-900" x-text="courseText(st, 'level')"></p>
                                    <p class="text-[10px] text-gray-400" x-text="courseText(st, 'subject')"></p>
                                </td>
                                <td class="py-3.5 px-4">
                                    <span class="font-black" :class="st.attendance === null ? 'text-gray-500' : 'text-emerald-600'" x-text="st.attendance_text"></span>
                                    <div class="w-16 bg-gray-100 rounded-full h-1 mt-1" x-show="st.attendance !== null"><div class="bg-emerald-500 h-1 rounded-full" :style="'width: ' + (st.attendance ?? 0) + '%'"></div></div>
                                </td>
                                <td class="py-3.5 px-4">
                                    <span class="font-black" :class="st.progress === null ? 'text-gray-500' : 'text-blue-600'" x-text="st.progress_text"></span>
                                    <div class="w-16 bg-gray-100 rounded-full h-1 mt-1" x-show="st.progress !== null"><div class="bg-blue-600 h-1 rounded-full" :style="'width: ' + (st.progress ?? 0) + '%'"></div></div>
                                </td>
                                <td class="py-3.5 px-4 font-bold" :class="parseInt(st.pendingTasks) > 0 ? 'text-amber-600' : 'text-emerald-600'" x-text="st.pendingTasks"></td>
                                <td class="py-3.5 px-4">
                                    <p class="font-black text-gray-900" x-text="st.latestAssessment"></p>
                                    <p class="text-[10px] text-gray-400" x-text="st.latestDate"></p>
                                </td>
                                <td class="py-3.5 px-4">
                                    <span :class="{
                                        'bg-amber-50 text-amber-700 border-amber-200/60': st.status === 'Needs Attention',
                                        'bg-emerald-50 text-emerald-700 border-emerald-200/60': st.status === 'Good',
                                        'bg-red-50 text-red-700 border-red-200/60': st.status === 'Intervention'
                                    }" class="px-2.5 py-1 rounded-full font-black text-[10px] border inline-flex items-center gap-1" x-text="st.status"></span>
                                </td>
                                <td class="py-3.5 px-4 text-right">
                                    <x-row-actions>
                                        <x-row-action icon="view" label="View student profile" x-on:click.stop="selectedStudent = st" />
                                    </x-row-actions>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <div class="flex items-center justify-between max-md:flex-col max-md:gap-3 pt-3 max-md:pt-0 border-t max-md:border-0 border-gray-100 text-xs">
                <span class="text-gray-400 font-semibold" x-text="'Showing ' + filteredStudents.length + ' of ' + students.length + ' students'"></span>
                <button type="button" class="m-only m-btn" @click="exportCsv()"><x-mobile-icon name="download" /> Export list</button>
            </div>
        </div>

        {{-- ── 4. QUICK STUDENT PROFILE MODAL ── --}}
        <div x-show="selectedStudent" x-cloak class="fixed inset-0 z-50 overflow-y-auto bg-gray-900/60 backdrop-blur-xs flex items-center justify-center p-4">
            <div @click.away="selectedStudent = null" class="bg-white rounded-3xl shadow-2xl border border-gray-100 w-full max-w-2xl p-6 sm:p-7 space-y-6 my-auto max-h-[90vh] overflow-y-auto transform transition-all">
                
                {{-- Drawer Header --}}
                <div class="flex items-start justify-between border-b border-gray-100 pb-4">
                    <div class="flex items-center gap-3.5">
                        <div class="w-12 h-12 rounded-full bg-blue-900 text-white font-black text-sm flex items-center justify-center shrink-0 shadow-sm">
                            <span x-text="selectedStudent?.name.split(' ').map(n=>n[0]).join('')"></span>
                        </div>
                        <div>
                            <h3 class="font-heading font-black text-lg text-gray-900" x-text="selectedStudent?.name"></h3>
                            <p class="text-xs text-gray-500 font-semibold" x-text="'ID: ' + selectedStudent?.id + ' • ' + courseText(selectedStudent, 'level') + ' • ' + courseText(selectedStudent, 'subject')"></p>
                        </div>
                    </div>
                    <button @click="selectedStudent = null" class="text-gray-400 hover:text-gray-600 font-bold text-xl cursor-pointer">✕</button>
                </div>

                {{-- 4 Mini KPI Cards --}}
                <div class="grid grid-cols-4 max-md:grid-cols-2 gap-2 text-center text-xs">
                    <div class="p-3 bg-gray-50 rounded-2xl">
                        <span class="font-black text-base block" :class="selectedStudent?.attendance == null ? 'text-gray-500' : 'text-emerald-600'" x-text="selectedStudent?.attendance == null ? '–' : selectedStudent.attendance + '%'"></span>
                        <span class="text-[10px] text-gray-400 font-bold">Attendance</span>
                    </div>

                    <div class="p-3 bg-gray-50 rounded-2xl">
                        <span class="font-black text-blue-600 text-base block" x-text="selectedStudent?.progress == null ? '–' : selectedStudent.progress + '%'"></span>
                        <span class="text-[10px] text-gray-400 font-bold">Overall Progress</span>
                    </div>

                    <div class="p-3 bg-gray-50 rounded-2xl">
                        <span class="font-black text-amber-600 text-base block" x-text="parseInt(selectedStudent?.pendingTasks)"></span>
                        <span class="text-[10px] text-gray-400 font-bold">Pending Tasks</span>
                    </div>

                    <div class="p-3 bg-gray-50 rounded-2xl">
                        <span class="font-black text-purple-700 text-base block" x-text="selectedStudent?.latestAssessment"></span>
                        <span class="text-[10px] text-gray-400 font-bold" x-text="'Latest Assessment (' + selectedStudent?.latestDate + ')'"></span>
                    </div>
                </div>

                {{-- Overview List --}}
                <div class="space-y-3">
                    <h4 class="font-heading font-black text-xs text-gray-400 uppercase tracking-wider">Overview</h4>

                    <div class="p-3.5 bg-blue-50/50 rounded-2xl border border-blue-100 flex items-center justify-between text-xs">
                        <div class="flex items-center gap-2.5">
                            <span class="w-6 h-6 rounded-lg bg-blue-100 text-blue-700 flex items-center justify-center font-bold text-xs shrink-0">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                            </span>
                            <div>
                                <strong class="text-gray-900 block font-bold">Catch-Up Status</strong>
                                <span class="text-gray-600 font-medium" x-text="selectedStudent?.catchup"></span>
                            </div>
                        </div>
                    </div>

                    <div class="p-3.5 bg-red-50/50 rounded-2xl border border-red-100 flex items-center justify-between text-xs">
                        <div class="flex items-center gap-2.5">
                            <span class="w-6 h-6 rounded-lg bg-red-100 text-red-700 flex items-center justify-center font-bold text-xs shrink-0">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            </span>
                            <div>
                                <strong class="text-gray-900 block font-bold">Intervention</strong>
                                <span class="text-gray-600 font-medium" x-text="selectedStudent?.intervention"></span>
                            </div>
                        </div>
                    </div>
                </div>

                <a :href="'{{ route('teacher.monitoring') }}?student=' + selectedStudent?.id" class="block py-2.5 px-3 bg-blue-600 hover:bg-blue-700 text-white text-xs font-extrabold rounded-xl transition-colors shadow-sm text-center">
                    View Full Progress
                </a>

            </div>
            </div>
        </div>

    </div>
</x-teacher-layout>
