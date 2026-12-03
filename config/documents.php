<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Document chunking (Day 13)
    |--------------------------------------------------------------------------
    |
    | The pipeline splits a document's extracted text into overlapping
    | chunks for retrieval (Day 15). Sizes are in characters, not
    | tokens — characters are deterministic and need no tokenizer.
    | Override with DOCUMENT_CHUNK_SIZE / DOCUMENT_CHUNK_OVERLAP in
    | .env; the overlap must be smaller than the chunk size.
    |
    */

    'chunk_size' => (int) env('DOCUMENT_CHUNK_SIZE', 1000),

    'chunk_overlap' => (int) env('DOCUMENT_CHUNK_OVERLAP', 200),
];
