<?php

namespace App\Core\Translation;

/** Something locale:check found in one language. */
final readonly class Finding
{
    /**
     * @param  string  $rule  "missing", "extra", "placeholders", "plural", "empty", "identical", "length", "key", "word", "chapter"
     * @param  string  $where  "<file>: <key>"
     * @param  string  $detail  What exactly, without a sentence: the placeholders, the word, the number of keys
     */
    public function __construct(
        public string $rule,
        public Severity $severity,
        public string $where,
        public string $detail = '',
    ) {}

    public function atMost(Severity $severity): self
    {
        return $this->severity->rank() > $severity->rank() ? new self($this->rule, $severity, $this->where, $this->detail) : $this;
    }
}
