<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlogPost;
use App\Models\Setting;
use App\Models\Testimonial;
use App\Services\AnnouncementBar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminContentController extends Controller
{
    /**
     * Display content management dashboard (Popup settings & Blog articles).
     */
    public function index(Request $request)
    {
        return redirect()->to(route('admin.dashboard').'#content');
    }

    /**
     * Update parent dashboard greeting popup settings and image.
     */
    public function updatePopup(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'body' => 'required|string|max:2000',
            'is_enabled' => 'nullable|boolean',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120',
        ]);

        if ($request->hasFile('image')) {
            // Delete old uploaded image if it was in uploads/popups/
            $oldImage = Setting::get('parent_greeting_image');
            if ($oldImage && str_starts_with($oldImage, 'uploads/popups/') && file_exists(public_path($oldImage))) {
                @unlink(public_path($oldImage));
            }

            $file = $request->file('image');
            $filename = 'greeting_'.time().'_'.uniqid().'.'.$file->getClientOriginalExtension();
            $file->move(public_path('uploads/popups'), $filename);

            Setting::set('parent_greeting_image', 'uploads/popups/'.$filename, 'content', 'Parent Greeting Popup Image');
        }

        Setting::set('parent_greeting_title', $validated['title'], 'content', 'Parent Greeting Popup Title');
        Setting::set('parent_greeting_body', $validated['body'], 'content', 'Parent Greeting Popup Message');
        Setting::set('parent_greeting_enabled', $request->boolean('is_enabled') ? '1' : '0', 'content', 'Parent Greeting Popup Enabled');

        return redirect()->to(route('admin.dashboard').'#content')
            ->with('success', 'Parent greeting popup settings updated successfully.');
    }

    /**
     * Update the homepage promotion bar and the poster pop-up switch.
     */
    public function updateAnnouncement(Request $request): RedirectResponse
    {
        $back = redirect()->to(route('admin.dashboard').'#content')->with('content_subtab', 'announcement');

        $validator = Validator::make($request->all(), [
            'bar_messages' => 'required|array|min:1|max:'.AnnouncementBar::MAX_MESSAGES,
            'bar_messages.*.icon' => ['nullable', Rule::in(AnnouncementBar::ICONS)],
            'bar_messages.*.headline' => 'required|string|max:60',
            'bar_messages.*.text' => 'nullable|string|max:100',
            'bar_button_label' => 'nullable|string|max:30',
            'bar_button_link' => ['nullable', 'required_with:bar_button_label', 'string', 'max:255', 'regex:#^(https?://|/(?!/))\S*$#i'],
            'bar_starts_on' => 'nullable|date_format:Y-m-d',
            'bar_ends_on' => ['nullable', 'date_format:Y-m-d', ...($request->filled('bar_starts_on') ? ['after_or_equal:bar_starts_on'] : [])],
        ], [
            'bar_button_link.regex' => 'The button link must start with / or https://.',
            'bar_ends_on.after_or_equal' => 'The last day cannot be before the first day.',
        ], [
            'bar_messages' => 'messages', 'bar_messages.*.icon' => 'icon', 'bar_messages.*.headline' => 'bold text',
            'bar_messages.*.text' => 'message', 'bar_button_label' => 'button text',
            'bar_button_link' => 'button link', 'bar_starts_on' => 'first day', 'bar_ends_on' => 'last day',
        ]);

        if ($validator->fails()) {
            return $back->withErrors($validator)->withInput()->with('error', $validator->errors()->first());
        }

        $values = [
            'enabled' => $request->boolean('bar_enabled') ? '1' : '0',
            'poster_enabled' => $request->boolean('bar_poster_enabled') ? '1' : '0',
        ];
        foreach (['button_label', 'button_link', 'starts_on', 'ends_on'] as $field) {
            $values[$field] = $request->input('bar_'.$field);
        }
        AnnouncementBar::save($values, $request->input('bar_messages'));

        return $back->with('success', 'Announcement bar and poster saved.');
    }

    /**
     * Store a newly created blog article.
     */
    public function storeBlog(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'category' => 'required|string|max:100',
            'excerpt' => 'nullable|string|max:500',
            'body' => 'required|string',
            'thumbnail' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120',
            'is_published' => 'nullable|boolean',
        ]);

        // Generate unique slug
        $baseSlug = Str::slug($validated['title']);
        $slug = $baseSlug;
        $count = 1;
        while (BlogPost::where('slug', $slug)->exists()) {
            $slug = "{$baseSlug}-{$count}";
            $count++;
        }

        $thumbnailPath = null;
        if ($request->hasFile('thumbnail')) {
            $file = $request->file('thumbnail');
            $filename = 'blog_'.time().'_'.uniqid().'.'.$file->getClientOriginalExtension();
            $file->move(public_path('uploads/blog'), $filename);
            $thumbnailPath = 'uploads/blog/'.$filename;
        }

        BlogPost::create([
            'user_id' => Auth::id() ?? 1,
            'title' => $validated['title'],
            'slug' => $slug,
            'category' => $validated['category'],
            'excerpt' => $validated['excerpt'] ?? Str::limit(strip_tags($validated['body']), 150),
            'body' => $validated['body'],
            'thumbnail' => $thumbnailPath,
            'published_at' => $request->boolean('is_published') ? now() : null,
        ]);

        return redirect()->to(route('admin.dashboard').'#content')
            ->with('success', 'Article published successfully.');
    }

    /**
     * Update an existing blog article.
     */
    public function updateBlog(Request $request, $id)
    {
        $post = BlogPost::findOrFail($id);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'category' => 'required|string|max:100',
            'excerpt' => 'nullable|string|max:500',
            'body' => 'required|string',
            'thumbnail' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120',
            'is_published' => 'nullable|boolean',
        ]);

        if ($validated['title'] !== $post->title) {
            $baseSlug = Str::slug($validated['title']);
            $slug = $baseSlug;
            $count = 1;
            while (BlogPost::where('slug', $slug)->where('id', '!=', $post->id)->exists()) {
                $slug = "{$baseSlug}-{$count}";
                $count++;
            }
            $post->slug = $slug;
        }

        if ($request->hasFile('thumbnail')) {
            // Delete old file if present
            if ($post->thumbnail && file_exists(public_path($post->thumbnail))) {
                @unlink(public_path($post->thumbnail));
            }

            $file = $request->file('thumbnail');
            $filename = 'blog_'.time().'_'.uniqid().'.'.$file->getClientOriginalExtension();
            $file->move(public_path('uploads/blog'), $filename);
            $post->thumbnail = 'uploads/blog/'.$filename;
        }

        $post->title = $validated['title'];
        $post->category = $validated['category'];
        $post->excerpt = $validated['excerpt'] ?? Str::limit(strip_tags($validated['body']), 150);
        $post->body = $validated['body'];

        if ($request->boolean('is_published')) {
            if (! $post->published_at) {
                $post->published_at = now();
            }
        } else {
            $post->published_at = null;
        }

        $post->save();

        return redirect()->to(route('admin.dashboard').'#content')
            ->with('success', 'Article updated successfully.');
    }

    /**
     * Remove the specified blog article.
     */
    public function destroyBlog($id)
    {
        $post = BlogPost::findOrFail($id);

        if ($post->thumbnail && file_exists(public_path($post->thumbnail))) {
            @unlink(public_path($post->thumbnail));
        }

        $post->delete();

        return redirect()->to(route('admin.dashboard').'#content')
            ->with('success', 'Article deleted successfully.');
    }

    /**
     * Testimonials for the home page "What Our Students Say" section and the
     * Success Stories page. Only real quotes, shared with permission.
     */
    public function storeTestimonial(Request $request): RedirectResponse
    {
        Testimonial::create($this->validatedTestimonial($request));

        return $this->backToTestimonials('Testimonial added.');
    }

    public function updateTestimonial(Request $request, Testimonial $testimonial): RedirectResponse
    {
        $testimonial->update($this->validatedTestimonial($request));

        return $this->backToTestimonials('Testimonial updated.');
    }

    public function toggleTestimonial(Testimonial $testimonial): RedirectResponse
    {
        $testimonial->update(['is_active' => ! $testimonial->is_active]);

        return $this->backToTestimonials($testimonial->is_active ? 'Testimonial is now shown on the website.' : 'Testimonial is now hidden from the website.');
    }

    public function destroyTestimonial(Testimonial $testimonial): RedirectResponse
    {
        $testimonial->delete();

        return $this->backToTestimonials('Testimonial deleted.');
    }

    /** @return array<string, mixed> */
    private function validatedTestimonial(Request $request): array
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'role' => 'required|string|max:100',
            'subject' => 'nullable|string|max:100',
            'quote' => 'required|string|max:1000',
            'rating' => 'required|integer|between:1,5',
            'is_active' => 'nullable|boolean',
        ]);
        $validated['is_active'] = $request->boolean('is_active');

        return $validated;
    }

    private function backToTestimonials(string $message): RedirectResponse
    {
        return redirect()->to(route('admin.dashboard').'#content')
            ->with('success', $message)
            ->with('content_subtab', 'testimonials');
    }
}
