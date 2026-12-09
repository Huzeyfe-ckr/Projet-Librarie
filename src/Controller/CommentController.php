<?php

namespace App\Controller;

use App\Entity\Comment;
use App\Entity\User;
use App\Form\CommentType;
use App\Repository\AnnouncementRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class CommentController extends AbstractController
{
    #[Route('/announcements/{id}/comments', name: 'comment_add', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function add(
        int $id,
        Request $request,
        AnnouncementRepository $announcements,
        EntityManagerInterface $em,
        #[CurrentUser] User $user,
    ): Response {
        $announcement = $announcements->findActiveById($id);
        if (null === $announcement) {
            throw $this->createNotFoundException('Annonce introuvable.');
        }

        $back = $this->redirectToRoute('announcement_show', ['id' => $id, '_fragment' => 'comments']);

        // Comme pour publier ou faire une demande : adresse email confirmée obligatoire
        if (!$user->isVerified()) {
            $this->addFlash('warning', 'Confirme d\'abord ton adresse email pour publier un avis (lien dans le bandeau en haut de la page).');

            return $back;
        }

        // Le composant Form vérifie le jeton CSRF et les contraintes de CommentType (3 à 1000 caractères)
        $form = $this->createForm(CommentType::class);
        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            $this->addFlash('error', $form->isSubmitted() ? $form->getErrors(true)->current()->getMessage() : 'Session expirée, réessaie.');

            return $back;
        }

        $content = (string) $form->get('content')->getData();

        $comment = (new Comment())
            ->setAnnouncement($announcement)
            ->setUser($user)
            ->setContent($content);

        $em->persist($comment);
        $em->flush();

        $this->addFlash('success', 'Ton avis a bien été publié.');

        return $back;
    }
}
