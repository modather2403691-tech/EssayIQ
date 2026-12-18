<?php
/** Normalize essay words while retaining offsets for readable matched excerpts. */
function essayiq_plagiarism_tokens(string $text): array
{
    if (preg_match_all('/[\p{L}\p{N}]+/u', $text, $matches, PREG_OFFSET_CAPTURE) === false) {
        return [];
    }

    $tokens = [];
    foreach ($matches[0] as [$word, $offset]) {
        $tokens[] = [
            'value' => mb_strtolower($word, 'UTF-8'),
            'offset' => (int) $offset,
            'length' => strlen($word),
        ];
    }

    return $tokens;
}

function essayiq_plagiarism_excerpt(string $text, array $tokens, int $start, int $length): string
{
    $tokenCount = count($tokens);
    if ($start < 0 || $start >= $tokenCount || $length < 1) {
        return '';
    }

    $last = min($tokenCount - 1, $start + min($length, 40) - 1);
    $byteStart = $tokens[$start]['offset'];
    $byteEnd = $tokens[$last]['offset'] + $tokens[$last]['length'];
    $excerpt = substr($text, $byteStart, $byteEnd - $byteStart);

    if ($start > 0) {
        $excerpt = '... ' . $excerpt;
    }
    if ($start + $length < $tokenCount || $length > 40) {
        $excerpt .= ' ...';
    }

    return $excerpt;
}

function essayiq_plagiarism_source_title(array $source, bool $isDuplicate = false): string
{
    $title = 'Submission #' . (int) $source['id'] . ' - ' . (string) $source['assignment_title']
        . ' (' . (string) $source['student_name'] . ')';
    if ($isDuplicate) {
        $suffix = ' (normalized text duplicate)';
        return mb_substr($title, 0, 255 - mb_strlen($suffix, 'UTF-8'), 'UTF-8') . $suffix;
    }

    return mb_substr($title, 0, 255, 'UTF-8');
}

/**
 * Compare one essay against other submitted essays using shared exact 8-word phrases.
 * The overall score counts each matched word position in the target essay only once.
 */
function essayiq_compare_internal_essays(string $essay, int $submissionId, array $sources): array
{
    $targetTokens = essayiq_plagiarism_tokens($essay);
    $targetValues = array_column($targetTokens, 'value');
    $targetCount = count($targetValues);

    if ($targetCount === 0) {
        throw new InvalidArgumentException('An empty essay cannot be scanned.');
    }

    $phraseLength = 8;
    $targetIndex = [];
    if ($targetCount >= $phraseLength) {
        for ($position = 0; $position <= $targetCount - $phraseLength; $position++) {
            $phrase = implode(' ', array_slice($targetValues, $position, $phraseLength));
            $targetIndex[$phrase][] = $position;
        }
    }

    $overallCoverage = [];
    $reports = [];
    foreach ($sources as $source) {
        if ((int) $source['id'] === $submissionId) {
            continue;
        }

        $sourceText = trim((string) ($source['essay_text'] ?? ''));
        $sourceTokens = essayiq_plagiarism_tokens($sourceText);
        $sourceValues = array_column($sourceTokens, 'value');
        if (!$sourceValues) {
            continue;
        }
        $matchedText = '';
        $sourceExcerpt = '';
        $sourceCoverage = [];

        if ($targetValues === $sourceValues) {
            foreach ($targetValues as $position => $_word) {
                $overallCoverage[$position] = true;
                $sourceCoverage[$position] = true;
            }
            $matchedText = essayiq_plagiarism_excerpt($essay, $targetTokens, 0, $targetCount);
            $sourceExcerpt = essayiq_plagiarism_excerpt($sourceText, $sourceTokens, 0, count($sourceValues));
        } elseif ($targetCount >= $phraseLength && count($sourceValues) >= $phraseLength) {
            $seenPhrases = [];
            $snippetPairs = [];
            $nextSnippetPosition = 0;

            for ($sourcePosition = 0; $sourcePosition <= count($sourceValues) - $phraseLength; $sourcePosition++) {
                $phrase = implode(' ', array_slice($sourceValues, $sourcePosition, $phraseLength));
                if (!isset($targetIndex[$phrase])) {
                    continue;
                }

                if (!isset($seenPhrases[$phrase])) {
                    $seenPhrases[$phrase] = true;
                    foreach ($targetIndex[$phrase] as $targetPosition) {
                        for ($offset = 0; $offset < $phraseLength; $offset++) {
                            $sourceCoverage[$targetPosition + $offset] = true;
                            $overallCoverage[$targetPosition + $offset] = true;
                        }
                    }
                }

                if (count($snippetPairs) >= 3 || $sourcePosition < $nextSnippetPosition) {
                    continue;
                }

                $targetPosition = $targetIndex[$phrase][0];
                $matchedLength = $phraseLength;
                while (
                    $targetPosition + $matchedLength < $targetCount
                    && $sourcePosition + $matchedLength < count($sourceValues)
                    && $targetValues[$targetPosition + $matchedLength] === $sourceValues[$sourcePosition + $matchedLength]
                ) {
                    $matchedLength++;
                }

                $snippetPairs[] = [
                    'matched' => essayiq_plagiarism_excerpt($essay, $targetTokens, $targetPosition, $matchedLength),
                    'source' => essayiq_plagiarism_excerpt($sourceText, $sourceTokens, $sourcePosition, $matchedLength),
                ];
                $nextSnippetPosition = $sourcePosition + $matchedLength;
            }

            if ($snippetPairs) {
                $matchedText = implode("\n...\n", array_column($snippetPairs, 'matched'));
                $sourceExcerpt = implode("\n...\n", array_column($snippetPairs, 'source'));
            }
        }

        $similarity = round(count($sourceCoverage) / $targetCount * 100, 2);
        if ($similarity <= 0) {
            continue;
        }

        $reports[] = [
            'source_title' => essayiq_plagiarism_source_title($source, $targetValues === $sourceValues),
            'source_url' => '/EssayIQ/admin/submissions.php#submission-' . (int) $source['id'],
            'similarity_percent' => $similarity,
            'matched_text' => $matchedText,
            'source_excerpt' => $sourceExcerpt,
        ];
    }

    usort($reports, static function (array $left, array $right): int {
        return $right['similarity_percent'] <=> $left['similarity_percent'];
    });

    return [
        'overall_similarity_percent' => round(count($overallCoverage) / $targetCount * 100, 2),
        'matches' => $reports,
    ];
}
