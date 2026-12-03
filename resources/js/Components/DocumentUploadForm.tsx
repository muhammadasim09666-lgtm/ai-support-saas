import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import TextInput from '@/Components/TextInput';
import { useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

/**
 * Upload form (Day 9): title + file. Posts to documents.store with
 * Inertia useForm, so validation errors come back inline and the
 * upload shows progress while the file is sent.
 *
 * Accepted files (Day 9): .txt, .md, .pdf up to 10 MB. Day 10 owns
 * the stricter validation and storage-path review.
 */
export default function DocumentUploadForm() {
    const { data, setData, post, processing, errors, reset, progress } =
        useForm<{
            title: string;
            file: File | null;
        }>({
            title: '',
            file: null,
        });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        post(route('documents.store'), {
            onSuccess: () => reset(),
        });
    };

    return (
        <form onSubmit={submit} className="mt-4 max-w-xl space-y-4">
            <div>
                <InputLabel htmlFor="title" value="Title" />

                <TextInput
                    id="title"
                    name="title"
                    value={data.title}
                    className="mt-1 block w-full"
                    autoComplete="off"
                    placeholder="e.g. Refund policy"
                    onChange={(e) => setData('title', e.target.value)}
                    required
                />

                <InputError message={errors.title} className="mt-2" />
            </div>

            <div>
                <InputLabel htmlFor="file" value="File" />

                <input
                    id="file"
                    name="file"
                    type="file"
                    accept=".txt,.md,.pdf"
                    className="mt-1 block w-full text-sm text-gray-700 file:mr-4 file:rounded-md file:border-0 file:bg-indigo-50 file:px-4 file:py-2 file:text-sm file:font-medium file:text-indigo-700 hover:file:bg-indigo-100"
                    onChange={(e) => {
                        const file = e.target.files?.[0] ?? null;
                        setData('file', file);
                        // Prefill the title from the file name when the
                        // user has not typed one yet.
                        if (file && !data.title) {
                            setData(
                                'title',
                                file.name.replace(/\.[^.]+$/, ''),
                            );
                        }
                    }}
                    required
                />

                <p className="mt-1 text-xs text-gray-500">
                    .txt, .md or .pdf, up to 10 MB. Uploaded documents
                    start as pending and are processed automatically.
                </p>

                <InputError message={errors.file} className="mt-2" />
            </div>

            {progress && (
                <div
                    className="h-2 w-full overflow-hidden rounded-full bg-gray-200"
                    role="progressbar"
                    aria-valuenow={progress.percentage}
                    aria-valuemin={0}
                    aria-valuemax={100}
                >
                    <div
                        className="h-full bg-indigo-600 transition-all"
                        style={{ width: `${progress.percentage}%` }}
                    />
                </div>
            )}

            <PrimaryButton disabled={processing}>
                {processing ? 'Uploading…' : 'Upload document'}
            </PrimaryButton>
        </form>
    );
}
