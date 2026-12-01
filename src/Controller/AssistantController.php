<?php

namespace App\Controller;

use App\Assistant\LibraryChatService;
use App\Assistant\RuleBasedAssistant;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/assistant')]
final class AssistantController extends AbstractController
{
    #[Route('', name: 'app_assistant_index', methods: ['GET'])]
    public function index(RuleBasedAssistant $ruleAssistant): Response
    {
        return $this->render('assistant/index.html.twig', [
            'suggestions' => $ruleAssistant->suggestions(),
        ]);
    }

    #[Route('/message', name: 'app_assistant_message', methods: ['POST'])]
    public function message(Request $request, LibraryChatService $chat): JsonResponse
    {
        $donnees = json_decode($request->getContent(), true);

        if (!\is_array($donnees)) {
            $donnees = [];
        }

        $jeton = (string) ($donnees['_token'] ?? $request->headers->get('X-CSRF-Token', ''));

        if (!$this->isCsrfTokenValid('assistant_message', $jeton)) {
            return $this->json(['error' => 'Jeton de sécurité invalide. Rechargez la page et réessayez.'], Response::HTTP_FORBIDDEN);
        }

        $question = trim((string) ($donnees['message'] ?? ''));

        if ('' === $question) {
            return $this->json(['error' => 'Le message ne peut pas être vide.'], Response::HTTP_BAD_REQUEST);
        }

        if (mb_strlen($question) > 1000) {
            $question = mb_substr($question, 0, 1000);
        }

        $historique = $this->nettoyerHistorique($donnees['history'] ?? []);

        return $this->json($chat->ask($question, $historique)->toArray());
    }

    /**
     * @return list<array{role: string, content: string}>
     */
    private function nettoyerHistorique(mixed $historique): array
    {
        if (!\is_array($historique)) {
            return [];
        }

        $propre = [];

        foreach (\array_slice($historique, -10) as $tour) {
            if (!\is_array($tour)) {
                continue;
            }

            $role = (string) ($tour['role'] ?? '');
            $contenu = trim((string) ($tour['content'] ?? ''));

            if (!\in_array($role, ['user', 'assistant'], true) || '' === $contenu) {
                continue;
            }

            $propre[] = [
                'role' => $role,
                'content' => mb_substr($contenu, 0, 2000),
            ];
        }

        return $propre;
    }
}
