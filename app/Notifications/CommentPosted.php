<?php

namespace App\Notifications;

use App\Models\Comment;
use Illuminate\Support\Str;

class CommentPosted extends InAppNotification
{
    public function __construct(
        public Comment $comment,
        public string $title,
        public string $url,
    ) {}

    /**
     * @return array{title: string, body: string, url: string}
     */
    public function toArray(object $notifiable): array
    {
        $author = $this->comment->author->name ?? __('Someone');

        return [
            'title' => $this->title,
            'body' => $author.': '.Str::limit($this->comment->body, 120),
            'url' => $this->url,
        ];
    }
}
