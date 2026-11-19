<?php

declare(strict_types=1);

namespace Qasimha\Payment\Controller\Webhook;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Serialize\Serializer\Json;
use Qasimha\Payment\Logger\Log;
use Qasimha\Payment\Model\Client\ClientProvider;
use Qasimha\Payment\Model\Webhook\EventProcessorFactory;
use Qasimha\Payment\Model\Webhook\ProcessingResult;

/**
 * POST qasimha/webhook: machine-to-machine, exempt from the form key, protected by the HMAC
 * signature the SDK verifies over the raw body.
 */
class Index implements HttpPostActionInterface, CsrfAwareActionInterface
{
    /**
     * Wires the request, the response factory, the client provider, the processor factory and the log.
     *
     * @param HttpRequest $request
     * @param RawFactory $raws
     * @param Json $json
     * @param ClientProvider $clients
     * @param EventProcessorFactory $processors
     * @param Log $log
     */
    public function __construct(
        private readonly HttpRequest $request,
        private readonly RawFactory $raws,
        private readonly Json $json,
        private readonly ClientProvider $clients,
        private readonly EventProcessorFactory $processors,
        private readonly Log $log
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute(): ResultInterface
    {
        try {
            $webhooks = $this->clients->get()->webhooks();
        } catch (LocalizedException $exception) {
            $this->log->error('webhook received but the module is not configured');

            return $this->respond(new ProcessingResult(ProcessingResult::NOT_CONFIGURED, 500));
        }

        $processor = $this->processors->create(['webhooks' => $webhooks]);
        $result = $processor->process((string) $this->request->getContent(), $this->request->getHeaders()->toArray());

        $context = [
            'outcome' => $result->outcome,
            'httpStatus' => $result->httpStatus,
            'eventId' => $result->eventId,
            'eventType' => $result->eventType,
            'reference' => $result->reference,
            'detail' => $result->detail,
        ];
        if ($result->accepted()) {
            $this->log->info('webhook processed', $context);
        } else {
            $this->log->warning('webhook rejected', $context);
        }

        return $this->respond($result);
    }

    /**
     * Answers with the outcome as JSON.
     *
     * @param ProcessingResult $result
     * @return Raw
     */
    private function respond(ProcessingResult $result): Raw
    {
        return $this->raws->create()
            ->setHttpResponseCode($result->httpStatus)
            ->setHeader('Content-Type', 'application/json', true)
            ->setContents($this->json->serialize(['outcome' => $result->outcome, 'eventId' => $result->eventId]));
    }

    /**
     * @inheritdoc
     */
    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    /**
     * @inheritdoc
     */
    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return true;
    }
}
