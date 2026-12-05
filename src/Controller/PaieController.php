<?php
namespace App\Controller;

use App\Entity\{Absence, BulletinPaie, Employee, Entreprise, LeaveRequest, User};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\{NumberType, TextType};
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;

#[Route('/paie')]
class PaieController extends AbstractController
{
    #[Route('', name: 'paie_index')]
    public function index(EntityManagerInterface $entityManager): Response
    {
        $entreprise = $this->getEntreprise();
        $currentPeriod = date('Y-m');

        $allBulletins = $entityManager->getRepository(BulletinPaie::class)->findAll();
        $bulletins = [];
        $currentMonthBulletins = [];

        foreach ($allBulletins as $bulletin) {
            $employee = $bulletin->employee;

            if ($employee && $employee->entreprise === $entreprise) {
                $bulletins[] = $bulletin;

                if ($bulletin->period === $currentPeriod) {
                    $currentMonthBulletins[] = $bulletin;
                }
            }
        }

        // Les vingt bulletins les plus récents sont affichés en premier.
        usort($bulletins, function (BulletinPaie $bulletinA, BulletinPaie $bulletinB) {
            $periodComparison = strcmp($bulletinB->period, $bulletinA->period);
            if ($periodComparison !== 0) {
                return $periodComparison;
            }

            return $bulletinB->id <=> $bulletinA->id;
        });

        $bulletins = array_slice($bulletins, 0, 20);

        $monthlyMass = 0;
        $bonusesCount = 0;

        foreach ($currentMonthBulletins as $bulletin) {
            $monthlyMass += $bulletin->getTotal();

            if ($bulletin->bonus > 0) {
                $bonusesCount++;
            }
        }

        return $this->render('paie/index.html.twig', [
            'bulletins' => $bulletins,
            'count' => count($currentMonthBulletins),
            'mass' => $monthlyMass,
            'bonuses' => $bonusesCount,
        ]);
    }

    // Crée un bulletin et calcule sa retenue à partir des congés du mois.
    #[Route('/new', name: 'paie_new')]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $bulletin = new BulletinPaie();
        $bulletin->period = date('Y-m');

        $formBuilder = $this->createFormBuilder($bulletin);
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
        $formBuilder->add('period', TextType::class, [
            'label' => 'Période (AAAA-MM)',
            'attr' => ['pattern' => '\d{4}-\d{2}'],
        ]);
        $formBuilder->add('bonus', NumberType::class, [
            'label' => 'Prime (DT)',
            'required' => false,
        ]);

        $form = $formBuilder->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $existingBulletin = $entityManager->getRepository(BulletinPaie::class)->findOneBy([
                'employee' => $bulletin->employee,
                'period' => $bulletin->period,
            ]);

            if ($existingBulletin) {
                $this->addFlash('error', 'Un bulletin existe déjà pour cet employé sur cette période.');
            } else {
                $bulletin->baseSalary = $bulletin->employee->baseSalary;
                $bulletin->bonus = (float) ($bulletin->bonus ?? 0);

                $monthStart = \DateTime::createFromFormat('Y-m-d', $bulletin->period . '-01');
                $monthEnd = (clone $monthStart)->modify('last day of this month')->setTime(23, 59, 59);
                $dailyRate = $bulletin->baseSalary / 26;

                $leaveRequests = $entityManager->getRepository(LeaveRequest::class)->findBy([
                    'employee' => $bulletin->employee,
                ]);

                $deduction = 0;
                foreach ($leaveRequests as $leaveRequest) {
                    if ($leaveRequest->startDate <= $monthEnd && $leaveRequest->endDate >= $monthStart) {
                        $deduction += $leaveRequest->salaryDeduction;
                    }
                }

                // Règle RH: toute absence non justifiée du mois est retenue sur salaire.
                $absences = $entityManager->getRepository(Absence::class)->findBy([
                    'employee' => $bulletin->employee,
                    'justified' => false,
                ]);

                foreach ($absences as $absence) {
                    if ($absence->startDate > $monthEnd || $absence->endDate < $monthStart) {
                        continue;
                    }

                    $overlapStart = $absence->startDate > $monthStart ? clone $absence->startDate : clone $monthStart;
                    $overlapEnd = $absence->endDate < $monthEnd ? clone $absence->endDate : clone $monthEnd;

                    $unjustifiedDays = $overlapStart->diff($overlapEnd)->days + 1;
                    $deduction += $dailyRate * $unjustifiedDays;
                }

                $bulletin->deduction = (float) $deduction;

                $entityManager->persist($bulletin);
                $entityManager->flush();

                $this->addFlash('success', 'Bulletin calculé avec la retenue du mois.');
                return $this->redirectToRoute('paie_index');
            }
        }

        return $this->render('crud/form.html.twig', [
            'form' => $form,
            'title' => 'Nouveau bulletin / prime',
            'back' => 'paie_index',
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
