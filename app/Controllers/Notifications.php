<?php

namespace App\Controllers;

use App\Models\NotificationModel;

/** The bell in the top bar: open a notification (marks it read), delete one or clear them all. */
class Notifications extends BaseController
{
    public function open(int $id)
    {
        $notes = new NotificationModel();
        $n     = $notes->where('user_id', session('user_id'))->find($id);
        if (! $n) {
            return redirect()->to('/dashboard');
        }
        if (! $n['read_at'] && ! in_array($n['type'], NotificationModel::STICKY, true)) {
            $notes->update($id, ['read_at' => date('Y-m-d H:i:s')]);
        }

        return redirect()->to(site_url($n['url'] ?: 'dashboard'));
    }

    /**
     * The bell refreshes itself every minute (layout script): runs the deadline check for staff and returns the unread
     * notifications, so a new API order or a deadline alert shows up without reloading the page.
     */
    public function poll()
    {
        $notes = new NotificationModel();
        if (in_array(session('user_role'), ['admin', 'user'], true)) {
            try {
                $notes->deadlineCheck();
            } catch (\Throwable $e) {
                log_message('error', 'Deadline check failed: ' . $e->getMessage());
            }
        }
        $rows = $notes->unreadFor((int) session('user_id'));

        return $this->response->setJSON([
            'ok'    => true,
            'count' => count($rows),
            'items' => array_map(static fn ($n) => [
                'id'    => (int) $n['id'],
                'type'  => (string) $n['type'],
                'title' => (string) $n['title'],
                'body'  => (string) $n['body'],
                'when'  => date('M j, g:i A', strtotime((string) $n['created_at'])),
                'url'   => site_url('notifications/' . $n['id']),
                'dismiss' => site_url('notifications/' . $n['id'] . '/dismiss'),
                'level' => NotificationModel::level((string) $n['type'], (string) $n['body']),
            ], $rows),
        ]);
    }

    public function readAll()
    {
        (new NotificationModel())->where('user_id', session('user_id'))->where('read_at', null)->whereNotIn('type', NotificationModel::STICKY)->set('read_at', date('Y-m-d H:i:s'))->update();

        return redirect()->back();
    }

    /** The × of one notification: removes it from this user's bell (sticky and deadline notices too). */
    public function dismiss(int $id)
    {
        return $this->dismissed((new NotificationModel())->dismiss((int) session('user_id'), [$id]));
    }

    /** "Clear all": removes every notification from this user's bell, the Super Rush / overdue ones included. */
    public function clear()
    {
        return $this->dismissed((new NotificationModel())->dismiss((int) session('user_id')));
    }

    /** Answers the bell script with JSON (and the new form token), or goes back to the page for a plain form post. */
    private function dismissed(int $count)
    {
        if ($this->request->isAJAX()) {
            $rows = (new NotificationModel())->unreadFor((int) session('user_id'));

            return $this->response->setJSON([
                'ok'      => true,
                'removed' => $count,
                'count'   => count($rows),
                'csrf'    => ['name' => csrf_token(), 'hash' => csrf_hash()],
            ]);
        }

        return redirect()->back();
    }
}
