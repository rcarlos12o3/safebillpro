<?php

namespace App\Traits;

use App\CoreFacturalo\Facturalo;
use App\Models\Tenant\Summary;
use Illuminate\Support\Facades\Log;
use DB;

trait SummaryTrait
{
    public function save($request) {
        $fact = DB::connection('tenant')->transaction(function () use($request) {
            $facturalo = new Facturalo();
            $facturalo->save($request->all());
            $facturalo->createXmlUnsigned();
            $service_pse_xml = $facturalo->servicePseSendXml();
            $facturalo->signXmlUnsigned($service_pse_xml['xml_signed']);
            $facturalo->senderXmlSignedSummary();

            return $facturalo;
        });

        $document = $fact->getDocument();

        return [
            'success' => true,
            'message' => "El resumen {$document->identifier} fue creado correctamente",
            'summary_id' => $document->id,
            'identifier' => $document->identifier,
        ];
    }

    public function query($id) {
        $document = Summary::find($id);

        $fact = DB::connection('tenant')->transaction(function () use($document) {
            $facturalo = new Facturalo();
            $facturalo->setDocument($document);
            $facturalo->setType('summary');
            $hasPseSend = $facturalo->hasPseSend();
            if($hasPseSend){
                $facturalo->pseQuerySummary();
            } else {
                $facturalo->statusSummary($document->ticket);
            }
            return $facturalo;
        });

        $response = $fact->getResponse();
        $status_code = isset($response['status_code']) && is_numeric($response['status_code'])
            ? (int) $response['status_code']
            : null;

        return [
            // 99 = rechazado, 98 = en proceso / sin CDR: no reportar como éxito
            'success' => !in_array($status_code, [98, 99], true),
            'message' => $response['description'],
        ];
    }


    public function getCustomErrorMessage($message, $exception) {

        $this->setCustomErrorLog($exception);

        return [
            'success' => false,
            'message' => $message
        ];

    }

    public function setCustomErrorLog($exception)
    {
        Log::error("Code: {$exception->getCode()} - Line: {$exception->getLine()} - Message: {$exception->getMessage()} - File: {$exception->getFile()}");
    }

    public function updateUnknownErrorStatus($id, $exception) {

        Summary::findOrFail($id)->update([
            'unknown_error_status_response' => true,
            'error_manually_regularized' => [
                'message' => $exception->getMessage(),
            ],
        ]);

    }


}
