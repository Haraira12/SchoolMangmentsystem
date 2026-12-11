<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\MessageTemplate;
use App\Services\CommunicationService;
use App\Services\TemplateRenderer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Step 7 — Message templates CRUD (current branch only).
 * View: view_communication. Writes: manage_communication.
 * One default per branch + type.
 */
class MessageTemplateController extends Controller
{
    public function __construct(private CommunicationService $communication) {}

    public function index(): InertiaResponse
    {
        Gate::authorize('view_communication');

        $templates = MessageTemplate::query()
            ->where('branch_id', $this->communication->branchId())
            ->orderBy('type')->orderBy('name')
            ->get()
            ->map(fn (MessageTemplate $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'type' => $t->type,
                'body' => $t->body,
                'is_default' => (bool) $t->is_default,
                'updated_at' => $t->updated_at?->toIso8601String(),
            ])
            ->all();

        return Inertia::render('Communication/Templates', [
            'templates' => $templates,
            'types' => MessageTemplate::TYPES,
            'placeholders' => TemplateRenderer::placeholderTokens(),
            'can' => $this->communication->can(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage_communication');
        $data = $this->validateTemplate($request);

        $template = MessageTemplate::withoutBranchScope()->create([
            'branch_id' => $this->communication->branchId(),
            'name' => $data['name'],
            'type' => $data['type'],
            'body' => $data['body'],
            'is_default' => (bool) ($data['is_default'] ?? false),
        ]);
        $this->enforceSingleDefault($template);

        AuditLog::record('message_template_created',
            "Message template '{$template->name}' ({$template->type}) created",
            $template->branch_id, $template);

        return redirect()->back()->with('success', "Template '{$template->name}' created.");
    }

    public function update(Request $request, MessageTemplate $messageTemplate): RedirectResponse
    {
        Gate::authorize('manage_communication');
        $this->communication->assertInBranch($messageTemplate);
        $data = $this->validateTemplate($request);

        $messageTemplate->update([
            'name' => $data['name'],
            'type' => $data['type'],
            'body' => $data['body'],
            'is_default' => (bool) ($data['is_default'] ?? false),
        ]);
        $this->enforceSingleDefault($messageTemplate);

        AuditLog::record('message_template_updated',
            "Message template '{$messageTemplate->name}' ({$messageTemplate->type}) updated",
            $messageTemplate->branch_id, $messageTemplate);

        return redirect()->back()->with('success', "Template '{$messageTemplate->name}' updated.");
    }

    public function destroy(MessageTemplate $messageTemplate): RedirectResponse
    {
        Gate::authorize('manage_communication');
        $this->communication->assertInBranch($messageTemplate);

        $name = $messageTemplate->name;
        $branchId = $messageTemplate->branch_id;
        $messageTemplate->delete();

        AuditLog::record('message_template_deleted',
            "Message template '{$name}' deleted", $branchId);

        return redirect()->back()->with('success', "Template '{$name}' deleted.");
    }

    private function validateTemplate(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(MessageTemplate::TYPES)],
            'body' => ['required', 'string', 'max:5000'],
            'is_default' => ['nullable', 'boolean'],
        ]);
    }

    /** Setting a default clears the flag on siblings of the same type. */
    private function enforceSingleDefault(MessageTemplate $template): void
    {
        if (! $template->is_default) {
            return;
        }
        MessageTemplate::withoutBranchScope()
            ->where('branch_id', $template->branch_id)
            ->where('type', $template->type)
            ->where('id', '!=', $template->id)
            ->update(['is_default' => false]);
    }
}
