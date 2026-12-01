<?php

namespace App\Assistant;

final class AssistantReply
{
    /**
     * @param list<string>                $suggestions
     * @param list<array<string, mixed>>  $books
     */
    public function __construct(
        public readonly string $message,
        public readonly array $suggestions = [],
        public readonly array $books = [],
        public readonly string $source = 'regles',
    ) {
    }

    /**
     * @return array{message: string, suggestions: list<string>, books: list<array<string, mixed>>, source: string}
     */
    public function toArray(): array
    {
        return [
            'message' => $this->message,
            'suggestions' => $this->suggestions,
            'books' => $this->books,
            'source' => $this->source,
        ];
    }
}
