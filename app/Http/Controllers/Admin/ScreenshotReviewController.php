<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ReviewScreenshot;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ScreenshotReviewController extends Controller
{
    public function index()
    {
        $screenshots = ReviewScreenshot::ordered()->get();
        $randomScreenshotOrder = Setting::get('screenshot_reviews_random_order', '0') === '1';

        return view('admin.screenshot-reviews.index', compact('screenshots', 'randomScreenshotOrder'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'screenshots' => 'required|array|min:1|max:100',
            'screenshots.*' => 'required|image|mimes:jpeg,png,jpg,gif,webp,avif|max:10240',
            'caption' => 'nullable|string|max:255',
        ]);

        $targetDir = Storage::disk('public')->path('review-screenshots');
        if (!File::isDirectory($targetDir)) {
            File::makeDirectory($targetDir, 0755, true);
        }

        $nextOrder = (ReviewScreenshot::max('sort_order') ?? 0) + 1;
        $caption = $request->filled('caption') ? trim($request->input('caption')) : null;
        $uploadedCount = 0;

        foreach ($request->file('screenshots', []) as $file) {
            if (!$file instanceof UploadedFile) {
                continue;
            }

            if (!$file->isValid()) {
                throw ValidationException::withMessages([
                    'screenshots' => $file->getErrorMessage() ?: 'One of the uploaded screenshots failed to upload.',
                ]);
            }

            $path = $file->store('review-screenshots', 'public');
            if ($path === false || empty($path)) {
                throw ValidationException::withMessages([
                    'screenshots' => 'Failed to save screenshot file to disk. Please check uploads directory permissions.',
                ]);
            }

            ReviewScreenshot::create([
                'image' => $path,
                'caption' => $caption,
                'sort_order' => $nextOrder++,
                'is_active' => true,
            ]);

            $uploadedCount++;
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'uploaded' => $uploadedCount,
                'message' => $uploadedCount . ' screenshot review(s) uploaded successfully.',
            ]);
        }

        return redirect()
            ->route('admin.screenshot-reviews.index')
            ->with('success', $uploadedCount . ' screenshot review(s) uploaded successfully.');
    }

    public function bulkAction(Request $request)
    {
        $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:review_screenshots,id',
            'action' => 'required|in:activate,deactivate,delete',
        ]);

        $ids = $request->input('ids');
        $action = $request->input('action');
        $count = count($ids);

        if ($action === 'activate') {
            ReviewScreenshot::whereIn('id', $ids)->update(['is_active' => true]);
            $message = "{$count} screenshot review(s) activated.";
        } elseif ($action === 'deactivate') {
            ReviewScreenshot::whereIn('id', $ids)->update(['is_active' => false]);
            $message = "{$count} screenshot review(s) hidden / deactivated.";
        } else {
            $shots = ReviewScreenshot::whereIn('id', $ids)->get();
            foreach ($shots as $shot) {
                if ($shot->image) {
                    Storage::disk('public')->delete($shot->image);
                }
            }
            ReviewScreenshot::whereIn('id', $ids)->delete();
            $message = "{$count} screenshot review(s) deleted permanently.";
        }

        return redirect()
            ->route('admin.screenshot-reviews.index')
            ->with('success', $message);
    }

    public function toggleRandomOrder(Request $request)
    {
        $current = Setting::get('screenshot_reviews_random_order', '0') === '1';
        $newState = $request->has('enabled')
            ? ($request->boolean('enabled') ? '1' : '0')
            : ($current ? '0' : '1');

        Setting::updateOrCreate(
            ['key' => 'screenshot_reviews_random_order'],
            ['value' => $newState]
        );
        Cache::forget('site_settings');

        return redirect()
            ->route('admin.screenshot-reviews.index')
            ->with('success', $newState === '1'
                ? 'Random screenshot reviews order is now ON for product pages.'
                : 'Random screenshot reviews order is now OFF (using serial order).');
    }

    public function update(Request $request, ReviewScreenshot $screenshotReview)
    {
        $request->validate([
            'caption' => 'nullable|string|max:255',
            'sort_order' => 'nullable|integer|min:0',
            'is_active' => 'nullable|boolean',
        ]);

        $screenshotReview->update([
            'caption' => $request->filled('caption') ? trim($request->input('caption')) : null,
            'sort_order' => (int) $request->input('sort_order', $screenshotReview->sort_order),
            'is_active' => $request->has('is_active'),
        ]);

        return redirect()
            ->route('admin.screenshot-reviews.index')
            ->with('success', 'Screenshot review updated.');
    }

    public function toggleActive(ReviewScreenshot $screenshotReview)
    {
        $screenshotReview->update([
            'is_active' => !$screenshotReview->is_active,
        ]);

        return redirect()
            ->route('admin.screenshot-reviews.index')
            ->with('success', $screenshotReview->is_active ? 'Screenshot review enabled.' : 'Screenshot review hidden.');
    }

    public function destroy(ReviewScreenshot $screenshotReview)
    {
        if ($screenshotReview->image) {
            Storage::disk('public')->delete($screenshotReview->image);
        }

        $screenshotReview->delete();

        return redirect()
            ->route('admin.screenshot-reviews.index')
            ->with('success', 'Screenshot review deleted.');
    }
}
