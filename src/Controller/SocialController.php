<?php
 
namespace App\Controller;
 
use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Attribute\Route;
 
final class SocialController extends AbstractController
{
    #[Route('/connect/github', name: 'connect_github_start')]
    public function connectGithub(ClientRegistry $clientRegistry): RedirectResponse
    {
        return $clientRegistry
            ->getClient('github')
            ->redirect(['user:email'], [
                'prompt' => 'select_account',
            ]);
    }
 
    #[Route('/connect/github/check', name: 'connect_github_check')]
    public function connectGithubCheck(): void
    {
    }
 
    #[Route('/connect/google', name: 'connect_google_start')]
    public function connectGoogle(ClientRegistry $clientRegistry): RedirectResponse
    {
        return $clientRegistry
            ->getClient('google')
            ->redirect(['email', 'profile'], [
                'prompt' => 'select_account',
            ]);
    }
 
    #[Route('/connect/google/check', name: 'connect_google_check')]
    public function connectGoogleCheck(): void
    {
    }
}
