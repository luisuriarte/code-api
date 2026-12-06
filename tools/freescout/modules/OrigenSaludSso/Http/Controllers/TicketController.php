<?php

namespace Modules\OrigenSaludSso\Http\Controllers;

use App\Conversation;
use App\Mailbox;
use App\Thread;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\OrigenSaludSso\Http\Middleware\OrigenSsoCustomerAuth;
use Modules\OrigenSaludSso\Services\CustomerResolver;

/**
 * Interfaz de tickets para clientes autenticados vía Origen Salud SSO.
 * Todas las consultas filtran por customer_id vinculados a la organización
 * activa (origen_org_id) y nunca exponen notas internas.
 */
class TicketController extends Controller
{
    public function index(Request $request, CustomerResolver $resolver)
    {
        $session = $this->session($request);
        $customerIds = $resolver->customerIdsForOrganization((int) $session['org_id']);

        $conversations = $customerIds === []
            ? collect()
            : Conversation::whereIn('customer_id', $customerIds)
                ->where('state', Conversation::STATE_PUBLISHED)
                ->where('status', '<>', Conversation::STATUS_SPAM)
                ->orderBy('updated_at', 'desc')
                ->limit(50)
                ->get();

        return view('origensaludsso::tickets', [
            'sso' => $session,
            'conversations' => $conversations,
        ]);
    }

    public function show(Request $request, int $id, CustomerResolver $resolver)
    {
        $session = $this->session($request);
        $conversation = $this->findAuthorizedConversation($id, $session, $resolver);

        if (!$conversation) {
            return response()->view('origensaludsso::error', [
                'message' => 'Conversación no encontrada o no pertenece a tu organización.',
                'portalUrl' => route('origensaludsso.tickets.index'),
            ], 403);
        }

        // Nunca exponer notas internas (Thread::TYPE_NOTE) ni borradores/review.
        $threads = Thread::where('conversation_id', $conversation->id)
            ->whereIn('type', [Thread::TYPE_CUSTOMER, Thread::TYPE_MESSAGE])
            ->where('state', Thread::STATE_PUBLISHED)
            ->orderBy('created_at', 'asc')
            ->get();

        return view('origensaludsso::ticket', [
            'sso' => $session,
            'conversation' => $conversation,
            'threads' => $threads,
        ]);
    }

    public function create(Request $request)
    {
        $session = $this->session($request);
        $this->requirePermission($session, 'support.create');

        return view('origensaludsso::create', [
            'sso' => $session,
        ]);
    }

    public function store(Request $request)
    {
        $session = $this->session($request);
        $this->requirePermission($session, 'support.create');

        $validated = $request->validate([
            'subject' => 'required|string|min:3|max:200',
            'body' => 'required|string|min:5|max:4000',
        ]);

        $mailboxId = (int) config('origensaludsso.mailbox_id', 0);
        $mailbox = $mailboxId > 0 ? Mailbox::find($mailboxId) : null;
        if (!$mailbox) {
            abort(503, 'Buzón de soporte no configurado.');
        }

        $customer = \App\Customer::find((int) $session['customer_id']);
        if (!$customer) {
            abort(403, 'Cliente de soporte no encontrado.');
        }

        $result = Conversation::create(
            [
                'type' => Conversation::TYPE_EMAIL,
                'subject' => trim($validated['subject']),
                'mailbox_id' => (int) $mailbox->id,
                'source_via' => Conversation::PERSON_CUSTOMER,
                'source_type' => Conversation::SOURCE_TYPE_WEB,
                'state' => Conversation::STATE_PUBLISHED,
                'status' => Conversation::STATUS_ACTIVE,
            ],
            [
                [
                    'type' => Thread::TYPE_CUSTOMER,
                    'body' => $this->formatBody((string) $validated['body']),
                    'status' => Thread::STATUS_ACTIVE,
                    'state' => Thread::STATE_PUBLISHED,
                    'source_type' => Thread::SOURCE_TYPE_WEB,
                ],
            ],
            $customer
        );

        if (!is_array($result) || empty($result['conversation'])) {
            abort(500, 'No se pudo crear la conversación de soporte.');
        }

        $conversation = $result['conversation'];
        $conversation->created_by_customer_id = (int) $customer->id;
        $conversation->save();

        if (!empty($result['thread'])) {
            $result['thread']->source_type = Thread::SOURCE_TYPE_WEB;
            $result['thread']->save();
        }

        return redirect()->route('origensaludsso.tickets.show', ['id' => $conversation->id]);
    }

    public function reply(Request $request, int $id, CustomerResolver $resolver)
    {
        $session = $this->session($request);
        $this->requirePermission($session, 'support.create');

        $conversation = $this->findAuthorizedConversation($id, $session, $resolver);
        if (!$conversation) {
            abort(403, 'Conversación no autorizada.');
        }

        $validated = $request->validate([
            'body' => 'required|string|min:2|max:4000',
        ]);

        $customer = \App\Customer::find((int) $session['customer_id']);
        if (!$customer) {
            abort(403, 'Cliente de soporte no encontrado.');
        }

        // Thread::createExtended actualiza estado/contadores de la conversación
        // y dispara los eventos reales de FreeScout (CustomerReplied).
        $thread = Thread::createExtended(
            [
                'type' => Thread::TYPE_CUSTOMER,
                'body' => $this->formatBody((string) $validated['body']),
                'customer_id' => (int) $customer->id,
                'created_by_customer_id' => (int) $customer->id,
                'state' => Thread::STATE_PUBLISHED,
            ],
            $conversation,
            $customer
        );

        if ($thread) {
            // FreeScout fuerza SOURCE_TYPE_API en createExtended; se corrige
            // a "web" para que el hilo refleje el canal real.
            $thread->source_type = Thread::SOURCE_TYPE_WEB;
            $thread->save();
        }

        return redirect()->route('origensaludsso.tickets.show', ['id' => $conversation->id]);
    }

    /** Convierte texto plano del cliente en HTML seguro preservando saltos de línea. */
    private function formatBody(string $body): string
    {
        return nl2br(htmlspecialchars($body, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }

    /** @return array<string, mixed> */
    private function session(Request $request): array
    {
        $session = $request->session()->get(OrigenSsoCustomerAuth::SESSION_KEY);
        if (!is_array($session) || empty($session['customer_id']) || empty($session['org_id'])) {
            abort(401, 'Sesión SSO no válida.');
        }

        return $session;
    }

    /** @param array<string, mixed> $session */
    private function requirePermission(array $session, string $permission): void
    {
        if (!in_array($permission, (array) ($session['permissions'] ?? []), true)) {
            abort(403, 'Sin permiso para operar tickets.');
        }
    }

    /**
     * @param array<string, mixed> $session
     */
    private function findAuthorizedConversation(int $id, array $session, CustomerResolver $resolver): ?Conversation
    {
        $customerIds = $resolver->customerIdsForOrganization((int) $session['org_id']);
        if ($customerIds === []) {
            return null;
        }

        return Conversation::where('id', $id)
            ->whereIn('customer_id', $customerIds)
            ->where('state', Conversation::STATE_PUBLISHED)
            ->first();
    }
}
