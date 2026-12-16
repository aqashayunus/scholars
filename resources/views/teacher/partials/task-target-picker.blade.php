{{-- "Assign To" for the create forms on the Tasks page. Follows the class chosen in the same form. --}}
<div x-data="taskTargetPicker()" class="space-y-2">
    <div>
        <label class="font-extrabold text-gray-900 block mb-1">Assign To *</label>
        <select name="assign_target" x-model="target" class="w-full bg-gray-50 border border-gray-200 rounded-xl pl-3.5 pr-9 py-2.5 text-xs font-bold outline-none cursor-pointer">
            <option value="all">All students in the class</option>
            <option value="selected">Selected students only</option>
        </select>
    </div>

    <div x-show="target === 'selected'" x-cloak class="p-3 bg-gray-50 border border-gray-200 rounded-xl space-y-2">
        <p x-show="!courseId" class="text-gray-500 font-medium">Select a class first to see its students.</p>
        <p x-show="courseId && students.length === 0" class="text-gray-500 font-medium">No students are enrolled in this class.</p>

        <div x-show="students.length > 0" class="space-y-2">
            <p class="font-extrabold text-gray-800" x-text="`${selected.length} of ${students.length} student(s) selected`"></p>
            <div class="max-h-40 overflow-y-auto space-y-1">
                <template x-for="st in students" :key="st.id">
                    <label class="flex items-center gap-2.5 p-2 rounded-xl bg-white border border-gray-200 cursor-pointer">
                        <input type="checkbox" name="student_ids[]" :value="st.id" x-model.number="selected" :disabled="target !== 'selected'" class="rounded text-blue-600 focus:ring-blue-500">
                        <span class="font-bold text-gray-900" x-text="st.name"></span>
                    </label>
                </template>
            </div>
            <p x-show="selected.length === 0" class="text-amber-700 font-bold">Select at least one student.</p>
        </div>
    </div>
</div>
