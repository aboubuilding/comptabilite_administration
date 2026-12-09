<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

/** Notifications de l'utilisateur connecté, et lui seul. */
class NotificationController extends Controller
{
    public function index(Request $request)
    {
        $u = $request->user();

        return view('notifications.index', ['notifications' => $u->notifications()->latest()->paginate(30)]);
    }

    public function lues(Request $request)
    {
        $request->user()->unreadNotifications->markAsRead();

        return $this->succes('Notifications marquées comme lues.', route('notifications.index'));
    }
}
