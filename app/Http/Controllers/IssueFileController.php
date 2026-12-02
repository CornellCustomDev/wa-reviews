<?php

namespace App\Http\Controllers;

use App\Models\Issue;
use App\Models\Item;
use Illuminate\Http\RedirectResponse;

/**
 * Lasting links to uploaded issue and item files. The files are private, so each request is authorized,
 * by the viewer's access to the issue or by the signature of a shared link, and then redirected to a
 * short-lived temporary URL.
 */
class IssueFileController extends Controller
{
    public function issue(Issue $issue, string $filename): RedirectResponse
    {
        return $this->redirectTo($issue->temporaryImageUrl($filename));
    }

    public function item(Issue $issue, Item $item, string $filename): RedirectResponse
    {
        abort_unless($item->issue_id === $issue->id, 404);

        return $this->redirectTo($item->temporaryImageUrl($filename));
    }

    public function sharedIssue(Issue $issue, string $filename): RedirectResponse
    {
        return $this->redirectTo($issue->temporaryImageUrl($filename, viaSignedLink: true));
    }

    public function sharedItem(Issue $issue, Item $item, string $filename): RedirectResponse
    {
        abort_unless($item->issue_id === $issue->id, 404);

        return $this->redirectTo($item->temporaryImageUrl($filename, viaSignedLink: true));
    }

    private function redirectTo(?string $temporaryUrl): RedirectResponse
    {
        abort_if($temporaryUrl === null, 404);

        return redirect()->away($temporaryUrl);
    }
}
