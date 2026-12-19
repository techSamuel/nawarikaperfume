<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ReviewScreenshot;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ScreenshotReviewController extends Controller
{
    public function index()
    {
        $screenshots = ReviewScreenshot::ordered()->get();
        return view('admin.screenshot-reviews.index', compact('screenshots'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'screenshots' => 'required|array|min:1',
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

        return redirect()
            ->route('admin.screenshot-reviews.index')
            ->with('success', $uploadedCount . ' screenshot review(s) uploaded successfully.');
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
