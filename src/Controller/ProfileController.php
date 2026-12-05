<?php

namespace App\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Constraints\File;

class ProfileController extends AbstractController
{
    // Affiche le profil et traite les modifications du compte RH.
    #[Route('/profile', name: 'app_profile')]
    public function edit(
        Request $request,
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $passwordHasher,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();

        $entreprise = $user->getEntreprise();
        if (!$entreprise) {
            throw $this->createAccessDeniedException('Aucune entreprise associée à ce compte RH.');
        }

        // Initialisation du formulaire avec les valeurs déjà enregistrées.
        $formBuilder = $this->createFormBuilder([
            'fullName' => $user->getFullName(),
            'email' => $user->getEmail(),
            'companyName' => $entreprise->getName(),
            'companyAddress' => $entreprise->getAddress(),
            'companyCity' => $entreprise->getCity(),
            'companyPhone' => $entreprise->getPhone(),
            'companyEmail' => $entreprise->getEmail(),
        ]);

        $formBuilder->add('fullName', TextType::class, [
            'label' => 'Nom complet',
            'constraints' => [new Assert\NotBlank()],
        ]);
        $formBuilder->add('email', EmailType::class, [
            'label' => 'Adresse e-mail RH',
            'constraints' => [
                new Assert\NotBlank(),
                new Assert\Email(),
            ],
        ]);
        $formBuilder->add('photo', FileType::class, [
            'label' => 'Photo de profil',
            'mapped' => false,
            'required' => false,
            'constraints' => [
                new File(
                    maxSize: '5M',
                    mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
                    mimeTypesMessage: 'Formats acceptés : JPG, PNG ou WEBP.',
                ),
            ],
        ]);
        $formBuilder->add('password', RepeatedType::class, [
            'type' => PasswordType::class,
            'mapped' => false,
            'required' => false,
            'first_options' => [
                'label' => 'Nouveau mot de passe',
                'constraints' => [
                    new Assert\Length(
                        min: 8,
                        minMessage: '8 caractères minimum',
                    ),
                ],
            ],
            'second_options' => ['label' => 'Confirmer le nouveau mot de passe'],
            'invalid_message' => 'Les mots de passe ne correspondent pas.',
        ]);
        $formBuilder->add('companyName', TextType::class, [
            'label' => 'Nom de l’entreprise',
            'constraints' => [new Assert\NotBlank()],
        ]);
        $formBuilder->add('companyAddress', TextType::class, [
            'label' => 'Adresse de l’entreprise',
            'constraints' => [new Assert\NotBlank()],
        ]);
        $formBuilder->add('companyCity', TextType::class, [
            'label' => 'Ville',
            'constraints' => [new Assert\NotBlank()],
        ]);
        $formBuilder->add('companyPhone', TextType::class, [
            'label' => 'Téléphone',
            'constraints' => [new Assert\NotBlank()],
        ]);
        $formBuilder->add('companyEmail', EmailType::class, [
            'label' => 'E-mail de l’entreprise',
            'constraints' => [
                new Assert\NotBlank(),
                new Assert\Email(),
            ],
        ]);

        $form = $formBuilder->getForm();
        $form->handleRequest($request);

        // Enregistrement séparé de la photo uniquement.
        if ($form->isSubmitted() && $request->request->has('save_photo')) {
            if (!$form->isValid()) {
                $this->addFormErrorsAsFlashes($form);
                return $this->redirectToRoute('app_profile');
            }

            /** @var UploadedFile|null $photo */
            $photo = $form->get('photo')->getData();

            if (!$photo) {
                $this->addFlash('error', 'Veuillez choisir une nouvelle photo avant de l’enregistrer.');
                return $this->redirectToRoute('app_profile');
            }

            $filename = $this->saveProfilePhoto($photo);
            if ($filename === null) {
                $this->addFlash('error', 'Le format de la photo n’est pas accepté. Utilisez JPG, PNG ou WEBP.');
                return $this->redirectToRoute('app_profile');
            }
            if ($filename === '') {
                return $this->redirectToRoute('app_profile');
            }

            $this->deleteOldProfilePhoto($user);
            $user->setProfilePhoto($filename);

            $entityManager->flush();
            $this->addFlash('success', 'Photo de profil mise à jour.');
            return $this->redirectToRoute('app_profile');
        }

        // Mise à jour complète des données personnelles et de l’entreprise.
        if ($form->isSubmitted() && $form->isValid()) {
            $formData = $form->getData();

            $existingUser = $entityManager->getRepository(User::class)->findOneBy([
                'email' => trim($formData['email']),
            ]);

            if ($existingUser && $existingUser !== $user) {
                $this->addFlash('error', 'Cette adresse e-mail est déjà utilisée.');
                return $this->redirectToRoute('app_profile');
            }

            $user->setFullName(trim($formData['fullName']));
            $user->setEmail(trim($formData['email']));

            $newPassword = $form->get('password')->getData();
            if ($newPassword) {
                $hashedPassword = $passwordHasher->hashPassword($user, $newPassword);
                $user->setPassword($hashedPassword);
            }

            /** @var UploadedFile|null $photo */
            $photo = $form->get('photo')->getData();
            if ($photo) {
                $filename = $this->saveProfilePhoto($photo);
                if ($filename === null) {
                    $this->addFlash('error', 'Le format de la photo n’est pas accepté. Utilisez JPG, PNG ou WEBP.');
                    return $this->redirectToRoute('app_profile');
                }
                if ($filename === '') {
                    return $this->redirectToRoute('app_profile');
                }

                $this->deleteOldProfilePhoto($user);
                $user->setProfilePhoto($filename);
            }

            $entreprise->setName(trim($formData['companyName']));
            $entreprise->setAddress(trim($formData['companyAddress']));
            $entreprise->setCity(trim($formData['companyCity']));
            $entreprise->setPhone(trim($formData['companyPhone']));
            $entreprise->setEmail(trim($formData['companyEmail']));

            $entityManager->flush();
            $this->addFlash('success', 'Profil et informations de l’entreprise mis à jour.');
            return $this->redirectToRoute('app_profile');
        }

        if ($form->isSubmitted()) {
            $this->addFormErrorsAsFlashes($form);
        }

        return $this->render('security/profile.html.twig', [
            'form' => $form,
            'user' => $user,
            'entreprise' => $entreprise,
        ]);
    }

    // Enregistre une nouvelle photo et retourne son nom de fichier.
    private function saveProfilePhoto(UploadedFile $photo): ?string
    {
        $extension = match ($photo->getMimeType()) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => null,
        };

        if (!$extension) {
            return null;
        }

        $directory = $this->getParameter('kernel.project_dir') . '/public/uploads/profiles';
        if (!is_dir($directory)) {
            mkdir($directory, 0775, true);
        }

        $filename = uniqid('rh_', true) . '.' . $extension;

        try {
            $photo->move($directory, $filename);
        } catch (\Throwable) {
            $this->addFlash('error', 'La photo n’a pas pu être enregistrée sur le serveur.');
            return '';
        }

        return $filename;
    }

    // Supprime l’ancien fichier de photo après son remplacement.
    private function deleteOldProfilePhoto(User $user): void
    {
        $oldPhoto = $user->getProfilePhoto();
        if (!$oldPhoto) {
            return;
        }

        $directory = $this->getParameter('kernel.project_dir') . '/public/uploads/profiles';
        $oldPath = $directory . '/' . $oldPhoto;

        if (is_file($oldPath)) {
            unlink($oldPath);
        }
    }

    // Transforme les erreurs détaillées du formulaire en messages flash simples.
    private function addFormErrorsAsFlashes($form): void
    {
        foreach ($form->getErrors(true) as $error) {
            $this->addFlash('error', $error->getMessage());
        }
    }
}
