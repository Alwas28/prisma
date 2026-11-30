{{-- Tautan unduh dokumen pendukung rekam riset. Variabel: $documents (Collection<ResearchRecordDocument>) --}}
@if ($documents->isNotEmpty())
    <div style="display:flex;gap:4px;flex-wrap:wrap;margin-top:5px">
        @foreach ($documents as $document)
            <a href="{{ route('research.documents.download', $document) }}" class="badge badge-gray" style="text-decoration:none;font-size:10.5px;font-weight:500" title="{{ $document->original_name }} · {{ $document->sizeLabel() }}">
                <i class="fa-solid fa-paperclip"></i>{{ Str::limit($document->label(), 40) }}
            </a>
        @endforeach
    </div>
@endif
