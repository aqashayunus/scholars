{{-- Admin > Curriculum & Classes > Learning Materials (8 Dec 2026): every teacher upload, read-only. --}}
@php
    $lm = $learningMaterials ?? ['rows' => [], 'total' => 0, 'thisWeek' => 0, 'teacherCount' => 0, 'missingFiles' => 0];
    $lmTeachers = collect($lm['rows'])->pluck('teacher')->unique()->sort()->values();
    $lmTypes = collect($lm['rows'])->pluck('type')->unique()->sort()->values();
@endphp

<div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
    <div class="bg-white rounded-2xl border border-gray-200/80 shadow-xs p-4">
        <p class="text-[11px] font-medium text-gray-500 uppercase tracking-wider">Total Materials</p>
        <p class="text-2xl font-bold text-gray-900 mt-1">{{ $lm['total'] }}</p>
    </div>
    <div class="bg-white rounded-2xl border border-gray-200/80 shadow-xs p-4">
        <p class="text-[11px] font-medium text-blue-600 uppercase tracking-wider">Uploaded in the last 7 days</p>
        <p class="text-2xl font-bold text-blue-900 mt-1">{{ $lm['thisWeek'] }}</p>
    </div>
    <div class="bg-white rounded-2xl border border-gray-200/80 shadow-xs p-4">
        <p class="text-[11px] font-medium text-emerald-600 uppercase tracking-wider">Teachers Uploading</p>
        <p class="text-2xl font-bold text-emerald-900 mt-1">{{ $lm['teacherCount'] }}</p>
    </div>
    <div class="bg-white rounded-2xl border border-gray-200/80 shadow-xs p-4">
        <p class="text-[11px] font-medium {{ $lm['missingFiles'] ? 'text-rose-600' : 'text-gray-500' }} uppercase tracking-wider">File Missing on Server</p>
        <p class="text-2xl font-bold {{ $lm['missingFiles'] ? 'text-rose-700' : 'text-gray-900' }} mt-1">{{ $lm['missingFiles'] }}</p>
    </div>
</div>

<div class="bg-white rounded-2xl border border-gray-200/80 shadow-xs overflow-hidden p-5">
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 mb-4">
        <div>
            <h2 class="font-semibold text-base text-gray-900">Learning Materials</h2>
            <p class="text-xs text-gray-400 font-normal">Files teachers have uploaded for their classes, newest first</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <select id="materialTeacherFilter" onchange="filterLearningMaterials()" class="bg-gray-50 border border-gray-200 rounded-xl pl-3 pr-8 py-1.5 text-xs outline-none focus:ring-2 focus:ring-blue-500 min-w-[160px] font-normal">
                <option value="all">All Teachers</option>
                @foreach($lmTeachers as $t)
                    <option value="{{ $t }}">{{ $t }}</option>
                @endforeach
            </select>
            <select id="materialTypeFilter" onchange="filterLearningMaterials()" class="bg-gray-50 border border-gray-200 rounded-xl pl-3 pr-8 py-1.5 text-xs outline-none focus:ring-2 focus:ring-blue-500 min-w-[130px] font-normal">
                <option value="all">All Types</option>
                @foreach($lmTypes as $type)
                    <option value="{{ $type }}">{{ $type }}</option>
                @endforeach
            </select>
            <input id="materialSearchInput" onkeyup="filterLearningMaterials()" type="text" placeholder="Search title, class, file..." class="bg-gray-50 border border-gray-200 rounded-xl px-3 py-1.5 text-xs outline-none focus:ring-2 focus:ring-blue-500 w-52 font-normal">
        </div>
    </div>

    <div class="overflow-x-auto admin-scrollbar">
        <table class="w-full text-left text-xs" id="learningMaterialsTable">
            <thead>
                <tr class="border-b border-gray-100 text-gray-400 font-medium uppercase text-[10px] bg-gray-50/50">
                    <th class="py-3 px-4">Uploaded</th>
                    <th class="py-3 px-4">Teacher</th>
                    <th class="py-3 px-4">Class &amp; Subject</th>
                    <th class="py-3 px-4">Material</th>
                    <th class="py-3 px-4">File</th>
                    <th class="py-3 px-4">Visibility</th>
                    <th class="py-3 px-4 text-right">Action</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($lm['rows'] as $row)
                    <tr class="hover:bg-gray-50/60 transition target-row material-row"
                        data-teacher="{{ $row['teacher'] }}"
                        data-type="{{ $row['type'] }}">
                        <td class="py-3.5 px-4 whitespace-nowrap">
                            <div class="text-gray-900 font-medium">{{ $row['uploaded_at']?->format('d M Y') ?? '—' }}</div>
                            <div class="text-[11px] text-gray-500">{{ $row['uploaded_at']?->format('h:i A') }}</div>
                            @if($row['edited_at'])
                                <div class="text-[10px] text-gray-400" title="Last edited {{ $row['edited_at']->format('d M Y, h:i A') }}">edited {{ $row['edited_at']->format('d M') }}</div>
                            @endif
                        </td>
                        <td class="py-3.5 px-4">
                            <div class="text-gray-900 font-medium">{{ $row['teacher'] }}</div>
                            @if($row['teacher_email'])
                                <div class="text-[11px] text-gray-500">{{ $row['teacher_email'] }}</div>
                            @endif
                        </td>
                        <td class="py-3.5 px-4">
                            <div class="text-gray-800">{{ $row['course'] }}</div>
                            <div class="text-[11px] text-blue-600 font-medium">{{ $row['subject'] }}@if($row['level']) <span class="text-gray-400 font-normal">· {{ $row['level'] }}</span>@endif</div>
                        </td>
                        <td class="py-3.5 px-4 max-w-[280px]">
                            <div class="text-gray-900 font-medium">{{ $row['title'] }}</div>
                            <div class="flex flex-wrap items-center gap-1.5 mt-0.5">
                                <span class="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 text-[10px] font-medium">{{ $row['type'] }}</span>
                                <span class="text-[11px] text-gray-500">{{ $row['topic'] }}</span>
                            </div>
                            @if($row['description'])
                                <div class="text-[11px] text-gray-400 mt-0.5 truncate" title="{{ $row['description'] }}">{{ $row['description'] }}</div>
                            @endif
                        </td>
                        <td class="py-3.5 px-4 max-w-[220px]">
                            <div class="text-gray-800 truncate" title="{{ $row['file_name'] }}">{{ $row['file_name'] }}</div>
                            <div class="text-[11px] text-gray-500">{{ $row['file_type'] ?: 'FILE' }} · {{ $row['file_size'] }}</div>
                            @unless($row['has_file'])
                                <div class="text-[10px] text-rose-600 font-medium">File missing on server</div>
                            @endunless
                        </td>
                        <td class="py-3.5 px-4 whitespace-nowrap">
                            <div class="text-gray-700">{{ $row['visibility'] === 'all' ? 'All students' : ucfirst($row['visibility']) }}</div>
                            <div class="text-[11px] {{ strtolower($row['status']) === 'published' ? 'text-emerald-600' : 'text-amber-600' }}">{{ $row['status'] }}</div>
                        </td>
                        <td class="py-3.5 px-4 text-right">
                            @if($row['has_file'])
                                <a href="{{ $row['download_url'] }}" class="inline-flex items-center gap-1 px-2.5 py-1 bg-blue-50 hover:bg-blue-100 text-blue-700 rounded-lg transition font-semibold text-[10px]" title="Download {{ $row['file_name'] }}">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                                    Download
                                </a>
                            @else
                                <span class="text-[10px] text-gray-400">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center py-6 text-gray-400">No learning materials have been uploaded yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
