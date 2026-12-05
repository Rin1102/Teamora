<?php

namespace App\Controller;

use App\Entity\Absence;
use App\Entity\Employee;
use App\Entity\Entreprise;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints\File;

#[Route('/pointage')]
class AbsenceController extends AbstractController
{
    // Affiche les absences de l’entreprise pour le mois demandé.
    #[Route('', name: 'absence_index')]
    public function index(Request $request, EntityManagerInterface $entityManager): Response
    {
        $entreprise = $this->getEntreprise();
        $month = $request->query->get('month', date('Y-m'));

        $allAbsences = $entityManager->getRepository(Absence::class)->findAll();
        $absences = [];

        foreach ($allAbsences as $absence) {
            $employee = $absence->employee;
            if (!$employee || $employee->entreprise !== $entreprise) {
                continue;
            }

            if ($month) {
                $monthStart = \DateTimeImmutable::createFromFormat('Y-m-d', $month . '-01');

                if ($monthStart) {
                    $monthEnd = $monthStart->modify('last day of this month')->setTime(23, 59, 59);

                    $startDate = \DateTime::createFromInterface($monthStart);
                    $endDate = \DateTime::createFromInterface($monthEnd);

                    if ($absence->startDate <= $endDate && $absence->endDate >= $startDate) {
                        $absences[] = $absence;
                    }
                } else {
                    $absences[] = $absence;
                }
            } else {
                $absences[] = $absence;
            }
        }

        // Trie les absences de la plus récente à la plus ancienne.
        usort($absences, function (Absence $absenceA, Absence $absenceB) {
            return $absenceB->startDate <=> $absenceA->startDate;
        });

        return $this->render('absence/index.html.twig', [
            'absences' => $absences,
            'month' => $month,
        ]);
    }

    // Crée une nouvelle absence et ajoute son justificatif si nécessaire.
    #[Route('/absence/new', name: 'absence_new')]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $absence = new Absence();

        $formBuilder = $this->createFormBuilder($absence);
        $formBuilder->add('employee', EntityType::class, [
            'label' => 'Employé concerné',
            'class' => Employee::class,
            'choice_label' => function (Employee $employee) {
                $position = $employee->position ?: 'Employé';
                return $employee->getFullName() . ' — ' . $position;
            },
            'query_builder' => function ($employeeRepository) {
                $queryBuilder = $employeeRepository->createQueryBuilder('employee');
                $queryBuilder->andWhere('employee.entreprise = :entreprise');
                $queryBuilder->setParameter('entreprise', $this->getEntreprise());
                $queryBuilder->orderBy('employee.lastName', 'ASC');
                return $queryBuilder;
            },
        ]);
        $formBuilder->add('type', ChoiceType::class, [
            'label' => 'Type d’absence',
            'choices' => array_combine(Absence::TYPES, Absence::TYPES),
        ]);
        $formBuilder->add('startDate', DateType::class, [
            'label' => 'Date de début',
            'widget' => 'single_text',
            'input' => 'datetime',
        ]);
        $formBuilder->add('endDate', DateType::class, [
            'label' => 'Date de fin',
            'widget' => 'single_text',
            'input' => 'datetime',
        ]);
        $formBuilder->add('reason', TextareaType::class, [
            'label' => 'Motif de l’absence',
            'required' => false,
        ]);
        $formBuilder->add('justified', ChoiceType::class, [
            'label' => 'Absence justifiée ?',
            'choices' => [
                'Oui' => true,
                'Non' => false,
            ],
            'expanded' => true,
        ]);
        $formBuilder->add('document', FileType::class, [
            'label' => 'Justificatif',
            'mapped' => false,
            'required' => false,
            'constraints' => [
                new File(
                    maxSize: '5M',
                    mimeTypes: ['application/pdf', 'image/jpeg', 'image/png'],
                    mimeTypesMessage: 'Formats acceptés : PDF, JPG ou PNG.',
                ),
            ],
        ]);
        $formBuilder->add('rhComment', TextareaType::class, [
            'label' => 'Commentaire du RH',
            'required' => false,
        ]);

        $form = $formBuilder->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var UploadedFile|null $document */
            $document = $form->get('document')->getData();

            if ($absence->justified && !$document) {
                $form->get('document')->addError(new FormError(
                    'Un justificatif est obligatoire pour une absence justifiée.'
                ));
            } elseif ($absence->endDate < $absence->startDate) {
                $form->addError(new FormError(
                    'La date de fin ne peut pas précéder la date de début.'
                ));
            } else {
                if ($document) {
                    $directory = $this->getParameter('kernel.project_dir') . '/public/uploads/absences';
                    if (!is_dir($directory)) {
                        mkdir($directory, 0775, true);
                    }

                    $extension = $document->guessExtension();
                    $filename = uniqid('absence_', true) . '.' . $extension;
                    $document->move($directory, $filename);
                    $absence->document = $filename;
                }

                $entityManager->persist($absence);
                $entityManager->flush();

                $this->addFlash('success', 'Absence enregistrée.');
                return $this->redirectToRoute('absence_index');
            }
        }

        return $this->render('absence/new.html.twig', [
            'form' => $form,
        ]);
    }

    // Retourne l’entreprise du responsable RH connecté.
    private function getEntreprise(): Entreprise
    {
        $user = $this->getUser();

        if (!$user instanceof User || !$user->getEntreprise()) {
            throw $this->createAccessDeniedException('Aucune entreprise associée à ce compte RH.');
        }

        return $user->getEntreprise();
    }
}
