<?php

namespace App\Http\Controllers;

use App\Enums\Peranan;
use App\Enums\StatusBidaan;
use App\Models\Bidaan;
use App\Services\AliranSemakanBidaan;
use App\Services\PerbincanganBidaan;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use JsonException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class TindakanSemakanController extends Controller
{
    public function decision(Request $request, int $bid, AliranSemakanBidaan $workflow)
    {
        $data = $request->validate([
            'versi' => 'required|integer|min:1',
            'semakan' => 'required|integer|min:0',
            'tindakan' => 'required|in:pulang,muktamad,buka',
            'alasan' => 'nullable|required_unless:tindakan,muktamad|string|max:1000',
            'sahkan' => 'accepted|required',
        ], [
            'alasan.required_unless' => 'Nyatakan alasan tindakan.',
            'alasan.max' => 'Alasan tidak boleh melebihi 1,000 aksara.',
            'sahkan.required' => 'Sahkan tindakan untuk seluruh Bidaan.',
            'sahkan.accepted' => 'Sahkan tindakan untuk seluruh Bidaan.',
        ]);
        try {
            $workflow->decision($bid, (int) $data['versi'], (int) $data['semakan'], $data['tindakan'], $data['alasan'] ?? null);
        } catch (DecryptException|JsonException $failure) {
            Log::warning('Review decision blocked: snapshot unavailable.', ['bidaan_id' => $bid, 'versi' => $data['versi']]);
            $message = 'Rekod penghantaran tidak dapat disahkan. Keputusan tidak direkodkan.';
            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 409);
            }

            return redirect()->back()->withInput()->withErrors(['keputusan' => $message]);
        } catch (HttpExceptionInterface $failure) {
            if ($request->expectsJson() || ! in_array($failure->getStatusCode(), [409, 422], true)) {
                throw $failure;
            }

            return redirect()->back()->withInput()->withErrors(['keputusan' => $failure->getMessage()]);
        }

        return redirect()->route('reviews.show', $bid)->with('status', 'Keputusan Bidaan direkodkan.');
    }

    public function bulk(Request $request, AliranSemakanBidaan $workflow)
    {
        abort_unless($request->user()->ptj?->kategori === 'JPNT'
            && $request->user()->penugasanPeranan->contains('peranan', Peranan::KetuaBidaan), 403);
        $data = $request->validate([
            'pilihan' => 'required|array|min:1|max:25',
            'pilihan.*' => 'required|string|distinct|regex:/^[1-9][0-9]*:[1-9][0-9]*:[0-9]+$/D',
            'sahkan' => 'sometimes|accepted',
        ], ['sahkan.accepted' => 'Sahkan semua Bidaan yang layak.']);
        $confirm = isset($data['sahkan']);
        $ids = array_map(fn ($selection) => (int) explode(':', $selection, 2)[0], $data['pilihan']);
        $bids = Bidaan::with(['ptj', 'aktivitiKewangan', 'kitaran'])->whereKey($ids)->get()->keyBy('id');
        $results = [];
        foreach ($data['pilihan'] as $selection) {
            [$id, $version, $revision] = array_map('intval', explode(':', $selection));
            $issue = null;
            $bid = $bids->get($id);
            try {
                $workflow->decision($id, $version, $revision, 'muktamad', null, preview: ! $confirm);
            } catch (DecryptException|JsonException $failure) {
                Log::warning('Review bulk decision blocked: snapshot unavailable.', ['bidaan_id' => $id, 'versi' => $version]);
                $issue = 'Rekod penghantaran tidak dapat disahkan. Keputusan tidak direkodkan.';
            } catch (HttpExceptionInterface $failure) {
                if (in_array($failure->getStatusCode(), [403, 404], true)) {
                    $bid = null;
                }
                $issue = match ($failure->getStatusCode()) {
                    403, 404 => 'Bidaan tidak tersedia dalam skop anda.',
                    409, 422 => $failure->getMessage(),
                    default => throw $failure,
                };
            }
            $results[] = ['selection' => $selection, 'bid' => $bid, 'issue' => $issue];
        }

        return response()->view('abm.review.bulk', compact('results', 'confirm'))->header('Cache-Control', 'private, no-store');
    }

    public function threads(Request $request, int $bid, PerbincanganBidaan $threads, AliranSemakanBidaan $workflow)
    {
        $record = Bidaan::with(['ptj', 'aktivitiKewangan', 'kitaran'])->findOrFail($bid);
        $filters = $request->validate([
            'thread' => 'sometimes|required|integer|min:1',
            'anggaran' => 'sometimes|required|integer|min:1',
            'butiran' => 'sometimes|required|integer|min:1',
            'kembali_os' => 'sometimes|required|integer|min:1',
            'kembali_versi' => 'sometimes|required|integer|min:1',
        ]);
        $query = $threads->visible($request->user(), $record);
        $selected = $request->filled('thread') ? (clone $query)->where('thread.id', $request->integer('thread'))->first() : null;
        abort_if($request->filled('thread') && ! $selected, 404);

        $reviewer = $workflow->reviewer($request->user(), $record);
        $listing = clone $query;
        if (isset($filters['anggaran'])) {
            $listing->where('thread.anggaran_id', $filters['anggaran']);
        }
        if (isset($filters['butiran'])) {
            $listing->where('thread.butiran_id', $filters['butiran']);
        }

        $submission = $workflow->latest($bid);
        $canReopen = $request->user()->penugasanPeranan->contains('peranan', Peranan::Superadmin);
        $list = $listing->orderByDesc('thread.terbuka')->orderByDesc('thread.id')->paginate(20)->withQueryString();
        $selected ??= $list->first();

        $total = $currentTotal = null;
        if ($reviewer || $canReopen) {
            try {
                $snapshot = $workflow->snapshot($submission);
            } catch (DecryptException|JsonException $failure) {
                Log::warning('Review thread snapshot unavailable.', ['bidaan_id' => $bid, 'versi' => $submission->versi]);

                return response()->view('abm.review.unavailable', ['bid' => $record, 'version' => $submission->versi], 409)
                    ->header('Cache-Control', 'private, no-store');
            }
            $total = $workflow->submittedTotal($snapshot);
            $current = $workflow->submittedTotal(app(\App\Services\BidaanSemasa::class)->project($record, $submission, $snapshot));
            if (! \Brick\Math\BigDecimal::of($total)->isEqualTo($current)) {
                $currentTotal = $current;
            }
        }

        return response()->view('abm.review.thread-page', [
            'bid' => $record, 'submission' => $submission, 'filters' => $filters,
            'version' => $submission->versi, 'latestVersion' => $submission->versi,
            'total' => $total, 'currentTotal' => $currentTotal,
            'canReopen' => $canReopen, 'reviewOpen' => $workflow->reviewOpen($record),
            'openDiscussionCount' => (clone $query)->where('thread.terbuka', true)->count(),
            'history' => $workflow->history($bid),
            'threads' => $list,
            'selected' => $selected, 'messages' => $selected ? $threads->messages($selected->id) : null,
            'reviewer' => $reviewer,
            'canWrite' => in_array($record->status, [StatusBidaan::DalamSemakan, StatusBidaan::Dikembalikan], true)
                && ! $request->user()->penugasanPeranan->contains('peranan', Peranan::Superadmin),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function write(Request $request, int $bid, PerbincanganBidaan $threads, ?int $thread = null)
    {
        $data = $request->validate([
            'versi' => 'required|integer|min:1',
            'anggaran' => $thread ? 'prohibited' : 'nullable|integer|min:1',
            'butiran' => $thread ? 'prohibited' : 'nullable|integer|min:1',
            'tindakan' => $thread ? 'required|in:balas,tutup,buka' : 'prohibited',
            'mesej' => $thread ? 'nullable|required_if:tindakan,balas|string|max:4000' : 'required|string|max:4000',
        ], [
            'mesej.required' => 'Masukkan mesej Ulasan/ Kuiri.',
            'mesej.required_if' => 'Masukkan balasan.',
            'mesej.max' => 'Mesej tidak boleh melebihi 4,000 aksara.',
        ]);
        $context = $request->validate([
            'konteks' => 'nullable|in:anggaran',
            'kembali_os' => 'nullable|integer|min:1',
            'kembali_versi' => 'nullable|integer|min:1',
            'konteks_os' => 'nullable|integer|min:1',
            'konteks_butiran' => 'nullable|integer|min:1',
            'konteks_versi' => 'nullable|integer|min:1',
            'konteks_halaman' => 'nullable|integer|min:1',
            'konteks_carian' => 'nullable|string|max:100',
            'konteks_susun' => 'nullable|in:rujukan,amaun-tinggi,amaun-rendah',
        ]);
        $id = $threads->write($bid, $data, $thread);
        if (($context['konteks'] ?? null) === 'anggaran') {
            return redirect()->to(route('reviews.show', array_filter([
                'bid' => $bid, 'thread' => $id, 'anggaran' => $context['konteks_os'] ?? null,
                'butiran' => $context['konteks_butiran'] ?? null, 'versi' => $context['konteks_versi'] ?? null,
                'page' => $context['konteks_halaman'] ?? null, 'carian' => $context['konteks_carian'] ?? null,
                'susun' => $context['konteks_susun'] ?? null,
            ])).'#thread-heading');
        }

        return redirect()->route('reviews.threads', array_filter([
            'bid' => $bid, 'thread' => $id,
            'kembali_os' => $context['kembali_os'] ?? null, 'kembali_versi' => $context['kembali_versi'] ?? null,
        ]));
    }
}
