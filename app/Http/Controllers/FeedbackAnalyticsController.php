<?php

namespace App\Http\Controllers;

use App\Enums\TicketState;
use App\Models\Clinic;
use App\Models\Feedback;
use App\Models\QueueTicket;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FeedbackAnalyticsController extends Controller
{
    private const CLINIC_TIMEZONE = 'Asia/Kuala_Lumpur';

    public function index(Request $request): View
    {
        $clinic = $this->currentClinic($request);
        $filters = $this->resolveFilters($request);

        $summaryRow = DB::table('feedbacks')
            ->join('queue_tickets', 'queue_tickets.id', '=', 'feedbacks.ticket_id')
            ->where('queue_tickets.clinic_id', $clinic->id)
            ->whereNull('queue_tickets.deleted_at')
            ->whereBetween('feedbacks.created_at', [$filters['from_utc'], $filters['to_utc']])
            ->selectRaw('COUNT(feedbacks.id) as total_responses, ROUND(AVG(feedbacks.rating), 2) as average_rating')
            ->first();

        $totalResponses = (int) ($summaryRow->total_responses ?? 0);
        $averageRating = $totalResponses > 0 && $summaryRow?->average_rating !== null
            ? round((float) $summaryRow->average_rating, 2)
            : null;

        $totalCompleted = QueueTicket::query()
            ->where('clinic_id', $clinic->id)
            ->where('state', TicketState::Completed->value)
            ->whereBetween(DB::raw('COALESCE(completed_at, created_at)'), [$filters['from_utc'], $filters['to_utc']])
            ->count();

        $responseRate = $totalCompleted > 0
            ? round(($totalResponses / $totalCompleted) * 100, 1)
            : 0.0;

        $groupedRatings = DB::table('feedbacks')
            ->join('queue_tickets', 'queue_tickets.id', '=', 'feedbacks.ticket_id')
            ->where('queue_tickets.clinic_id', $clinic->id)
            ->whereNull('queue_tickets.deleted_at')
            ->whereBetween('feedbacks.created_at', [$filters['from_utc'], $filters['to_utc']])
            ->selectRaw('feedbacks.rating, COUNT(feedbacks.id) as count')
            ->groupBy('feedbacks.rating')
            ->pluck('count', 'rating');

        $distribution = collect([5, 4, 3, 2, 1])->map(function (int $star) use ($groupedRatings, $totalResponses): array {
            $count = (int) ($groupedRatings[$star] ?? 0);
            $percentage = $totalResponses > 0 ? round(($count / $totalResponses) * 100, 1) : 0.0;

            return [
                'rating' => $star,
                'count' => $count,
                'percentage' => $percentage,
            ];
        })->values()->all();

        // Strict anonymity: select ONLY feedbacks columns — never patients or ticket numbers.
        $comments = Feedback::query()
            ->join('queue_tickets', 'queue_tickets.id', '=', 'feedbacks.ticket_id')
            ->where('queue_tickets.clinic_id', $clinic->id)
            ->whereNull('queue_tickets.deleted_at')
            ->whereBetween('feedbacks.created_at', [$filters['from_utc'], $filters['to_utc']])
            ->when($filters['rating'] !== null, function (Builder $query) use ($filters): void {
                $query->where('feedbacks.rating', $filters['rating']);
            })
            ->select([
                'feedbacks.id',
                'feedbacks.rating',
                'feedbacks.comment',
                'feedbacks.created_at',
            ])
            ->orderByDesc('feedbacks.created_at')
            ->orderByDesc('feedbacks.id')
            ->paginate(15)
            ->withQueryString();

        return view('staff.feedback.index', [
            'clinic' => $clinic,
            'from' => $filters['from'],
            'to' => $filters['to'],
            'ratingFilter' => $filters['rating_param'],
            'totalResponses' => $totalResponses,
            'averageRating' => $averageRating,
            'totalCompleted' => $totalCompleted,
            'responseRate' => $responseRate,
            'distribution' => $distribution,
            'comments' => $comments,
            'timezone' => self::CLINIC_TIMEZONE,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $clinic = $this->currentClinic($request);
        $filters = $this->resolveFilters($request);

        $filename = 'careq-feedback-'.now(self::CLINIC_TIMEZONE)->toDateString().'.csv';

        return response()->streamDownload(function () use ($clinic, $filters): void {
            $handle = fopen('php://output', 'w');

            if ($handle === false) {
                return;
            }

            fputcsv($handle, ['submitted_at', 'rating', 'comment']);

            // Strict anonymity: never join patients or select ticket_number.
            $rows = DB::table('feedbacks')
                ->join('queue_tickets', 'queue_tickets.id', '=', 'feedbacks.ticket_id')
                ->where('queue_tickets.clinic_id', $clinic->id)
                ->whereNull('queue_tickets.deleted_at')
                ->whereBetween('feedbacks.created_at', [$filters['from_utc'], $filters['to_utc']])
                ->when($filters['rating'] !== null, function ($query) use ($filters): void {
                    $query->where('feedbacks.rating', $filters['rating']);
                })
                ->select([
                    'feedbacks.created_at',
                    'feedbacks.rating',
                    'feedbacks.comment',
                ])
                ->orderByDesc('feedbacks.created_at')
                ->orderByDesc('feedbacks.id')
                ->cursor();

            foreach ($rows as $row) {
                $submittedAt = $row->created_at !== null
                    ? Carbon::parse($row->created_at, 'UTC')
                        ->timezone(self::CLINIC_TIMEZONE)
                        ->format('Y-m-d H:i:s')
                    : '';

                fputcsv($handle, [
                    $submittedAt,
                    (int) $row->rating,
                    $this->neutralizeCsvFormula($row->comment),
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Neutralize spreadsheet formula injection payloads.
     */
    private function neutralizeCsvFormula(?string $value): string
    {
        $text = (string) ($value ?? '');

        if ($text !== '' && preg_match('/^[=+\-@\t\r]/', $text) === 1) {
            return "'".$text;
        }

        return $text;
    }

    /**
     * @return array{from: string, to: string, from_utc: Carbon, to_utc: Carbon, rating: int|null, rating_param: string}
     */
    private function resolveFilters(Request $request): array
    {
        $todayLocal = now(self::CLINIC_TIMEZONE);
        $defaultFrom = $todayLocal->copy()->subDays(29)->toDateString();
        $defaultTo = $todayLocal->toDateString();

        $fromDate = $this->parseDateOrDefault($request->query('from'), $defaultFrom);
        $toDate = $this->parseDateOrDefault($request->query('to'), $defaultTo);

        if ($fromDate->gt($toDate)) {
            [$fromDate, $toDate] = [$toDate, $fromDate];
        }

        $rawRating = (string) $request->query('rating', 'all');
        $rating = in_array($rawRating, ['1', '2', '3', '4', '5'], true) ? (int) $rawRating : null;

        return [
            'from' => $fromDate->toDateString(),
            'to' => $toDate->toDateString(),
            'from_utc' => $fromDate->copy()->startOfDay()->utc(),
            'to_utc' => $toDate->copy()->endOfDay()->utc(),
            'rating' => $rating,
            'rating_param' => $rating !== null ? (string) $rating : 'all',
        ];
    }

    private function parseDateOrDefault(mixed $input, string $fallback): Carbon
    {
        if (is_string($input) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $input) === 1) {
            try {
                return Carbon::createFromFormat('Y-m-d', $input, self::CLINIC_TIMEZONE);
            } catch (\Throwable) {
                // Fall back to default range.
            }
        }

        return Carbon::createFromFormat('Y-m-d', $fallback, self::CLINIC_TIMEZONE);
    }

    private function currentClinic(Request $request): Clinic
    {
        $clinic = $request->user()?->clinic;

        if ($clinic === null) {
            abort(403, 'Your account is not assigned to a clinic.');
        }

        return $clinic;
    }
}
