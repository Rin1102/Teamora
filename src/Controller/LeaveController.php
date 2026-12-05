<?php
namespace App\Controller;

use App\Entity\{Employee, Entreprise, LeaveRequest, User};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\{ChoiceType, DateType, TextareaType};
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;

#[Route('/leaves')]
class LeaveController extends AbstractController
{
    // Affiche les congés des employés appartenant à l’entreprise du RH.
    #[Route('', name: 'leave_index')]
    public function index(EntityManagerInterface $entityManager): Response
    {
        $entreprise = $this->getEntreprise();
        $allLeaves = $entityManager->getRepository(LeaveRequest::class)->findAll();

        $leaves = [];
        foreach ($allLeaves as $leaveRequest) {
            $employee = $leaveRequest->employee;
            if ($employee && $employee->entreprise === $entreprise) {
                $leaves[] = $leaveRequest;
            }
        }

        // Trie les congés du plus récent au plus ancien.
        usort($leaves, function (LeaveRequest $leaveA, LeaveRequest $leaveB) {
            return $leaveB->startDate <=> $leaveA->startDate;
        });

        return $this->render('leave/index.html.twig', [
            'leaves' => $leaves,
            'count' => count($leaves),
        ]);
    }

    // Crée un congé approuvé et met à jour le solde de l’employé.
    #[Route('/new', name: 'leave_new')]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $leaveRequest = new LeaveRequest();

        $formBuilder = $this->createFormBuilder($leaveRequest);
        $formBuilder->add('employee', EntityType::class, [
            'label' => 'Employé',
            'class' => Employee::class,
            'query_builder' => function ($employeeRepository) {
                $queryBuilder = $employeeRepository->createQueryBuilder('employee');
                $queryBuilder->andWhere('employee.entreprise = :entreprise');
                $queryBuilder->setParameter('entreprise', $this->getEntreprise());
                $queryBuilder->orderBy('employee.lastName', 'ASC');
                return $queryBuilder;
            },
        ]);
        $formBuilder->add('type', ChoiceType::class, [
            'label' => 'Type',
            'choices' => array_combine(LeaveRequest::TYPES, LeaveRequest::TYPES),
        ]);
        $formBuilder->add('startDate', DateType::class, [
            'label' => 'Début',
            'widget' => 'single_text',
            'input' => 'datetime',
        ]);
        $formBuilder->add('endDate', DateType::class, [
            'label' => 'Fin',
            'widget' => 'single_text',
            'input' => 'datetime',
        ]);
        $formBuilder->add('reason', TextareaType::class, [
            'label' => 'Motif',
            'required' => false,
        ]);

        $form = $formBuilder->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($leaveRequest->endDate < $leaveRequest->startDate) {
                $form->addError(new \Symfony\Component\Form\FormError('La date de fin précède la date de début.'));
            } else {
                $employee = $leaveRequest->employee;

                $totalDays = $leaveRequest->getDays();
                $paidDays = min($employee->leaveBalance, $totalDays);
                $unpaidDays = max(0, $totalDays - $paidDays);

                $leaveRequest->status = LeaveRequest::APPROVED;
                $leaveRequest->paid = $unpaidDays === 0;
                $leaveRequest->salaryDeduction = round(($employee->baseSalary / 26) * $unpaidDays, 3);
                $employee->leaveBalance = max(0, $employee->leaveBalance - $paidDays);

                $today = new \DateTime('today');
                if ($leaveRequest->startDate <= $today && $leaveRequest->endDate >= $today) {
                    $employee->status = 'En congé';
                } else {
                    $employee->status = 'Actif';
                }

                $entityManager->persist($leaveRequest);
                $entityManager->flush();

                return $this->redirectToRoute('leave_index');
            }
        }

        return $this->render('leave/form.html.twig', [
            'form' => $form,
            'title' => 'Enregistrer un congé',
            'back' => 'leave_index',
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
