<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Tournament;
use App\Entity\User;
use App\Exception\TournamentMessageException;
use App\Form\TournamentMessageType;
use App\Repository\TournamentMessageRepository;
use App\Security\Voter\TournamentVoter;
use App\Service\TournamentMessagingService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Lets an organizer email the players of their tournament.
 */
final class TournamentMessageController extends AbstractController
{
    public function __construct(
        private readonly TournamentMessagingService $messagingService,
        private readonly TournamentMessageRepository $messageRepository,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/tournaments/{id}/messages', name: 'tournament_messages', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function index(Request $request, Tournament $tournament, #[CurrentUser] User $user): Response
    {
        $this->denyAccessUnlessGranted(TournamentVoter::MANAGE_REGISTRATIONS, $tournament);

        $form = $this->createForm(TournamentMessageType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();

            try {
                $message = $this->messagingService->send($tournament, $user, $data['subject'], $data['body'], $data['replyToSender']);
                $this->addFlash('success', $this->translator->trans('flash.success.tournament_message_sent', [
                    '%count%' => $message->getRecipientCount(),
                ]));

                return $this->redirectToRoute('tournament_messages', ['id' => $tournament->getId()]);
            } catch (TournamentMessageException $e) {
                // Shown again below with the text the organizer typed
                $this->addFlash('error', $this->translator->trans($e->getMessage(), [
                    '%limit%' => TournamentMessagingService::DAILY_LIMIT,
                ]));
            }
        }

        return $this->render('tournament/messages.html.twig', [
            'tournament' => $tournament,
            'form' => $form,
            'recipients' => $this->messagingService->getRecipients($tournament),
            'remaining' => $this->messagingService->getRemainingCount($tournament),
            'dailyLimit' => TournamentMessagingService::DAILY_LIMIT,
            'messages' => $this->messageRepository->findByTournament($tournament),
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
