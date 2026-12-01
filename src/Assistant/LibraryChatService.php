<?php

namespace App\Assistant;

use Psr\Log\LoggerInterface;
use Symfony\AI\Agent\AgentInterface;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Orchestrateur hybride : tente le LLM local (Ollama) et retombe
 * automatiquement sur le moteur à règles s'il est indisponible.
 */
final class LibraryChatService
{
    private ?bool $ollamaDisponible = null;

    public function __construct(
        private readonly AgentInterface $agent,
        private readonly RuleBasedAssistant $ruleAssistant,
        private readonly HttpClientInterface $httpClient,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(OLLAMA_ENDPOINT)%')]
        private readonly string $ollamaEndpoint = 'http://127.0.0.1:11434',
        #[Autowire('%env(bool:AI_ASSISTANT_LLM)%')]
        private readonly bool $llmEnabled = true,
    ) {
    }

    /**
     * @param list<array{role?: string, content?: string}> $history
     */
    public function ask(string $question, array $history = []): AssistantReply
    {
        $question = trim($question);

        if ('' === $question) {
            return new AssistantReply(
                'Posez-moi une question sur le catalogue, la disponibilité d\'un livre ou les conditions d\'emprunt.',
                $this->ruleAssistant->suggestions(),
            );
        }

        if ($this->llmEnabled && $this->ollamaEstDisponible()) {
            try {
                return $this->demanderAuLlm($question, $history);
            } catch (\Throwable $exception) {
                $this->logger->warning('Échec de l\'assistant Ollama, repli sur le moteur à règles.', [
                    'exception' => $exception,
                ]);
                // On évite de retenter le LLM pour le reste de la requête.
                $this->ollamaDisponible = false;
            }
        }

        return $this->ruleAssistant->answer($question);
    }

    /**
     * @param list<array{role?: string, content?: string}> $history
     */
    private function demanderAuLlm(string $question, array $history): AssistantReply
    {
        $messages = new MessageBag();

        foreach (\array_slice($history, -10) as $tour) {
            if (!\is_array($tour)) {
                continue;
            }

            $role = (string) ($tour['role'] ?? '');
            $contenu = trim((string) ($tour['content'] ?? ''));

            if ('' === $contenu) {
                continue;
            }

            if ('assistant' === $role) {
                $messages->add(Message::ofAssistant($contenu));
            } elseif ('user' === $role) {
                $messages->add(Message::ofUser($contenu));
            }
        }

        $messages->add(Message::ofUser($question));

        $contenu = $this->agent->call($messages)->getContent();

        if (!\is_string($contenu) || '' === trim($contenu)) {
            throw new \RuntimeException('Réponse vide ou invalide renvoyée par l\'agent Ollama.');
        }

        return new AssistantReply(trim($contenu), [], [], 'ollama');
    }

    private function ollamaEstDisponible(): bool
    {
        if (null !== $this->ollamaDisponible) {
            return $this->ollamaDisponible;
        }

        try {
            $response = $this->httpClient->request('GET', rtrim($this->ollamaEndpoint, '/').'/api/tags', [
                'timeout' => 1.5,
                'max_duration' => 2.0,
            ]);

            $this->ollamaDisponible = 200 === $response->getStatusCode();
        } catch (TransportExceptionInterface) {
            $this->ollamaDisponible = false;
        } catch (\Throwable) {
            $this->ollamaDisponible = false;
        }

        return $this->ollamaDisponible;
    }
}
