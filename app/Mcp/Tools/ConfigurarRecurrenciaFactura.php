<?php

namespace App\Mcp\Tools;

use App\Http\Controllers\FacturasController;
use App\Mcp\Support\McpContext;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('configurar_recurrencia_factura')]
#[Description('Programa, cambia o apaga la recurrencia de una factura (como la casilla "Factura recurrente"): cada N meses el día indicado, Infocus genera la factura del ciclo y la ENVÍA sola al cliente. Confirma con Héctor día, cada cuántos meses y que quiere el envío automático antes de activarla.')]
class ConfigurarRecurrenciaFactura extends InfocusTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'factura_id' => $schema->string()->description('Id de la factura (buscar_facturas). Si es una factura generada por una recurrencia, se cambia la programación original.')->required(),
            'activar' => $schema->boolean()->description('true programa o cambia la recurrencia (por defecto); false la apaga.'),
            'dia' => $schema->integer()->description('Día del mes del ciclo, 1 a 31 (si el mes es más corto se usa su último día). Por defecto, el día de la fecha de la factura.'),
            'cada_meses' => $schema->integer()->description('Cada cuántos meses, 1 a 12 (1 = mensual, 12 = anual). Por defecto 1.'),
        ];
    }

    protected function run(Request $request, McpContext $ctx): Response
    {
        $ctx->allow('facturas.update', write: true);
        $d = $request->validate([
            'factura_id' => 'required|string', 'activar' => 'nullable|boolean',
            'dia' => 'nullable|integer|min:1|max:31', 'cada_meses' => 'nullable|integer|min:1|max:12',
        ]);
        $store = $this->store('facturas.json');
        $invoice = $store->find($d['factura_id']);
        abort_if(!$invoice, 404);

        // Una factura hija de una recurrencia se programa desde su factura original.
        $target = $invoice;
        if (empty($invoice['recurrencia']) && !empty($invoice['recurrencia_origen_id'])) {
            $target = $store->find((string) $invoice['recurrencia_origen_id']) ?: $invoice;
        }
        $actual = (array) ($target['recurrencia'] ?? []);

        if (array_key_exists('activar', $d) && $d['activar'] === false) {
            if (!$actual) {
                return Response::text("La factura {$target['numero']} no tiene recurrencia: no hay nada que apagar.");
            }
            $actual['enabled'] = false;
            $actual['disabled_at'] = now()->toIso8601String();
            $this->tracked('facturas.json', $target['id'], "Apagó la recurrencia de la factura {$target['numero']}", fn () => $store->update($target['id'], ['recurrencia' => $actual]));

            return Response::text("Recurrencia apagada en la factura {$target['numero']}. No se generarán ni enviarán más facturas de este ciclo.");
        }

        $dia = (int) ($d['dia'] ?? $actual['day_of_month'] ?? (int) date('j', strtotime((string) ($target['fecha'] ?? 'today'))));
        $meses = (int) ($d['cada_meses'] ?? $actual['every_months'] ?? 1);
        $rec = app(FacturasController::class)->recurrenceFor($target, $dia, $meses);
        if (!empty($actual['last_sent_at'])) {
            $rec['last_sent_at'] = $actual['last_sent_at'];
        }
        $this->tracked('facturas.json', $target['id'], "Programó la recurrencia de la factura {$target['numero']}", fn () => $store->update($target['id'], ['recurrencia' => $rec]));

        return Response::text(sprintf(
            'Recurrencia activa en la factura %s (%s): %s, el día %d. Próxima generación y envío automático al cliente: %s.',
            $target['numero'], $target['cliente'] ?? 'cliente', $rec['every_months'] === 1 ? 'cada mes' : "cada {$rec['every_months']} meses",
            $rec['day_of_month'], $rec['next_send']
        ));
    }
}
