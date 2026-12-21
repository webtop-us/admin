<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use WebtopUs\Admin\Tools\Tool;
use WebtopUs\Admin\Tools\Tools;

class ToolController
{
    /**
     * The tools shown now, whether the admin may run them, the status of the caches, drivers, storage link and maintenance mode, and the bypass link while maintenance mode is on.
     */
    public function index(): JsonResponse
    {
        $this->authorizeView();

        return response()->json([
            'data' => array_map(fn (Tool $tool): array => $tool->toDefinition(), Tools::visible()),
            'status' => Tools::status(),
            'maintenance_bypass_url' => Tools::maintenanceBypassUrl(),
            'abilities' => ['run' => Gate::allows(Tools::RUN_GATE)],
        ]);
    }

    /**
     * Run one tool, found by its key among the tools shown now. A failed tool is still a 200, with `failed` set, so its output can be shown.
     */
    public function run(string $tool): JsonResponse
    {
        $this->authorizeView();
        abort_unless(Gate::allows(Tools::RUN_GATE), 403);

        $result = (Tools::find($tool) ?? abort(404))->run();
        $response = response()->json($result->toArray());

        foreach ($result->cookies() as $cookie) {
            $response->withCookie($cookie);
        }

        return $response;
    }

    /**
     * Answer 404 while it is off, so the routes stay cacheable, and 403 without the view gate.
     */
    private function authorizeView(): void
    {
        abort_unless(Tools::isEnabled(), 404);
        abort_unless(Gate::allows(Tools::VIEW_GATE), 403);
    }
}
