<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\TutorNotification;
use App\Services\Portal\PortalNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class NotificationController extends Controller
{
    public function __construct(
        protected PortalNotificationService $notifications
    ) {}

    public function index(Request $request)
    {
        $tutor = Auth::guard('tutor')->user();
        $onlyUnread = $request->boolean('nao_lidas', false);
        $category = $request->filled('categoria') ? (string) $request->query('categoria') : null;

        $query = TutorNotification::with('pet')
            ->where('tutor_id', $tutor->id)
            ->when($onlyUnread, fn ($q) => $q->unread())
            ->when($category && array_key_exists($category, TutorNotification::CATEGORIES), fn ($q) => $q->where('category', $category))
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $items = $query->paginate(20)->withQueryString();
        $unreadCount = $this->notifications->unreadCount($tutor);
        $categories = TutorNotification::CATEGORIES;

        return view('portal.notifications.index', compact(
            'items',
            'unreadCount',
            'onlyUnread',
            'category',
            'categories'
        ));
    }

    public function markRead($id)
    {
        $tutor = Auth::guard('tutor')->user();
        $notification = TutorNotification::findOrFail($id);

        abort_unless(Gate::forUser($tutor)->allows('update', $notification), 404);

        $notification->markAsRead();

        if ($notification->action_url && str_starts_with($notification->action_url, url('/portal'))) {
            return redirect()->to($notification->action_url);
        }

        return redirect()
            ->route('portal.notifications.index')
            ->with('status', 'Notificação marcada como lida.');
    }

    public function markAllRead()
    {
        $tutor = Auth::guard('tutor')->user();
        $this->notifications->markAllRead($tutor);

        return redirect()
            ->route('portal.notifications.index')
            ->with('status', 'Todas as notificações foram marcadas como lidas.');
    }

    public function preferences()
    {
        $tutor = Auth::guard('tutor')->user();

        return view('portal.notifications.preferences', compact('tutor'));
    }

    public function updatePreferences(Request $request)
    {
        $tutor = Auth::guard('tutor')->user();

        $this->notifications->updatePreferences($tutor, [
            'whatsapp_opt_in' => $request->boolean('whatsapp_opt_in'),
            'notify_whatsapp' => $request->boolean('notify_whatsapp'),
            'notify_email' => $request->boolean('notify_email'),
            'portal_notify_appointments' => $request->boolean('portal_notify_appointments'),
            'portal_notify_vaccines' => $request->boolean('portal_notify_vaccines'),
            'portal_notify_exams' => $request->boolean('portal_notify_exams'),
            'portal_notify_orders' => $request->boolean('portal_notify_orders'),
            'portal_notify_marketing' => $request->boolean('portal_notify_marketing'),
        ], $request->ip());

        return redirect()
            ->route('portal.preferences.edit')
            ->with('status', 'Preferências de comunicação atualizadas com sucesso.');
    }
}
