<?php

namespace App\Services\Embeddings;

/**
 * Day 14 — pure vector math for retrieval (Day 15 uses this).
 *
 * Cosine similarity: 1.0 means the vectors point the same way
 * (identical direction), 0.0 means orthogonal (no shared signal),
 * -1.0 means exactly opposite. Mock embeddings are non-negative,
 * so their similarities land in [0, 1]; real providers can
 * produce negative components, so the full [-1, 1] range is
 * supported. The result is clamped to [-1, 1] so floating-point
 * drift can never return 1.0000000002.
 *
 * A zero vector has no direction, so similarity with one is
 * defined as 0.0 instead of dividing by zero.
 */
class VectorMath
{
    public static function cosineSimilarity(array $a, array $b): float
    {
        if (count($a) !== count($b)) {
            throw new \InvalidArgumentException(
                'Cannot compare vectors of different dimensions: '.count($a).' vs '.count($b).'.'
            );
        }

        $dot = 0.0;
        $normA = 0.0;
        $normB = 0.0;

        foreach ($a as $index => $valueA) {
            $valueB = $b[$index];
            $dot += $valueA * $valueB;
            $normA += $valueA * $valueA;
            $normB += $valueB * $valueB;
        }

        $lengthA = sqrt($normA);
        $lengthB = sqrt($normB);

        if ($lengthA === 0.0 || $lengthB === 0.0) {
            return 0.0;
        }

        return max(-1.0, min(1.0, $dot / ($lengthA * $lengthB)));
    }
}
