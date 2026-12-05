<?php
namespace App\Controller;

use App\Entity\Entreprise;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Symfony\Component\Validator\Constraints as Assert;

class SecurityController extends AbstractController
{
    // Affiche la page de connexion avec les informations du pare-feu de Symfony.
    #[Route('/login', name: 'app_login')]
    public function login(AuthenticationUtils $authenticationUtils): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('app_dashboard');
        }

        $lastUsername = $authenticationUtils->getLastUsername();
        $authenticationError = $authenticationUtils->getLastAuthenticationError();

        return $this->render('security/login.html.twig', [
            'last_username' => $lastUsername,
            'error' => $authenticationError,
        ]);
    }

    // Construit le formulaire d'inscription, puis crée l'entreprise et son RH.
    #[Route('/register', name: 'app_register')]
    public function register(
        Request $request,
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $passwordHasher,
    ): Response {
        $form = $this->createFormBuilder();
        $form->add('fullName', TextType::class, [
            'label' => 'Nom complet',
            'constraints' => [
                new Assert\NotBlank(),
            ],
        ]);
        $form->add('email', EmailType::class, [
            'label' => 'Adresse e-mail RH',
            'constraints' => [
                new Assert\NotBlank(),
                new Assert\Email(),
            ],
        ]);
        $form->add('password', RepeatedType::class, [
            'type' => PasswordType::class,
            'first_options' => ['label' => 'Mot de passe'],
            'second_options' => ['label' => 'Confirmer le mot de passe'],
            'invalid_message' => 'Les mots de passe ne correspondent pas.',
            'constraints' => [
                new Assert\Length(
                    min: 8,
                    minMessage: '8 caractères minimum',
                ),
            ],
        ]);
        $form->add('companyName', TextType::class, [
            'label' => 'Nom de l’entreprise',
            'constraints' => [new Assert\NotBlank()],
        ]);
        $form->add('companyAddress', TextType::class, [
            'label' => 'Adresse de l’entreprise',
            'constraints' => [new Assert\NotBlank()],
        ]);
        $form->add('companyCity', TextType::class, [
            'label' => 'Ville',
            'constraints' => [new Assert\NotBlank()],
        ]);
        $form->add('companyPhone', TextType::class, [
            'label' => 'Téléphone',
            'constraints' => [new Assert\NotBlank()],
        ]);
        $form->add('companyEmail', EmailType::class, [
            'label' => 'Adresse e-mail de l’entreprise',
            'constraints' => [
                new Assert\NotBlank(),
                new Assert\Email(),
            ],
        ]);

        $form = $form->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $formData = $form->getData();

            // Recherche de l'entreprise avant de créer les entités.
            $entrepriseRepository = $entityManager->getRepository(Entreprise::class);
            $entreprise = $entrepriseRepository->findOneBy([
                'name' => trim($formData['companyName']),
            ]);

            if ($entreprise && $entreprise->getRh()) {
                $this->addFlash('error', 'Cette entreprise possède déjà un responsable RH.');
                return $this->redirectToRoute('app_register');
            }

            if (!$entreprise) {
                $entreprise = new Entreprise();
                $entreprise->setName($formData['companyName']);
                $entreprise->setAddress($formData['companyAddress']);
                $entreprise->setCity($formData['companyCity']);
                $entreprise->setPhone($formData['companyPhone']);
                $entreprise->setEmail($formData['companyEmail']);
            }

            // Création du compte RH avec un mot de passe hashé.
            $user = new User();
            $user->setFullName($formData['fullName']);
            $user->setEmail($formData['email']);
            $hashedPassword = $passwordHasher->hashPassword($user, $formData['password']);
            $user->setPassword($hashedPassword);
            $user->setEntreprise($entreprise);
            $entreprise->setRh($user);

            // Doctrine enregistrera les deux objets ensemble.
            $entityManager->persist($entreprise);
            $entityManager->persist($user);
            $entityManager->flush();

            $this->addFlash('success', 'Entreprise et compte RH créés, connectez-vous.');
            return $this->redirectToRoute('app_login');
        }

        return $this->render('security/register.html.twig', [
            'form' => $form,
        ]);
    }

    // Symfony gère réellement la déconnexion grâce au pare-feu.
    #[Route('/logout', name: 'app_logout')]
    public function logout(): never
    {
        throw new \LogicException('Handled by the firewall.');
    }
}
