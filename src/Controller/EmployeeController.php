<?php
namespace App\Controller;

use App\Entity\{Department, Employee, Entreprise, User};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\{ChoiceType, DateType, EmailType, IntegerType, NumberType, TextType};
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;

#[Route('/employees')]
class EmployeeController extends AbstractController
{
    #[Route('', name: 'employee_index')]
    public function index(Request $request, EntityManagerInterface $entityManager): Response
    {
        $entreprise = $this->getEntreprise();
        $search = trim((string) $request->query->get('q'));

        $queryBuilder = $entityManager->getRepository(Employee::class)->createQueryBuilder('employee');
        $queryBuilder->andWhere('employee.entreprise = :entreprise');
        $queryBuilder->setParameter('entreprise', $entreprise);
        $queryBuilder->orderBy('employee.lastName', 'ASC');

        if ($search !== '') {
            $queryBuilder->andWhere(
                'employee.firstName LIKE :search OR employee.lastName LIKE :search OR employee.position LIKE :search OR employee.email LIKE :search'
            );
            $queryBuilder->setParameter('search', '%' . $search . '%');
        }

        $employees = $queryBuilder->getQuery()->getResult();

        return $this->render('employee/index.html.twig', [
            'employees' => $employees,
            'q' => $search,
        ]);
    }

    #[Route('/new', name: 'employee_new')]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $entreprise = $this->getEntreprise();

        $employee = new Employee();
        $employee->entreprise = $entreprise;

        $employeeCount = $entityManager->getRepository(Employee::class)->count([
            'entreprise' => $entreprise,
        ]);
        $employee->matricule = 'EMP-' . str_pad((string) ($employeeCount + 1), 4, '0', STR_PAD_LEFT);

        return $this->saveEmployee($request, $entityManager, $employee, 'Ajouter un employé');
    }

    #[Route('/{id}', name: 'employee_show', requirements: ['id' => '\d+'])]
    public function show(int $id, EntityManagerInterface $entityManager): Response
    {
        $employee = $entityManager->getRepository(Employee::class)->find($id);
        if (!$employee) {
            throw $this->createNotFoundException('Employé introuvable.');
        }

        $this->assertEntreprise($employee->entreprise);

        return $this->render('employee/show.html.twig', [
            'e' => $employee,
        ]);
    }

    #[Route('/{id}/edit', name: 'employee_edit')]
    public function edit(
        int $id,
        Request $request,
        EntityManagerInterface $entityManager,
    ): Response {
        $employee = $entityManager->getRepository(Employee::class)->find($id);
        if (!$employee) {
            throw $this->createNotFoundException('Employé introuvable.');
        }

        $this->assertEntreprise($employee->entreprise);

        return $this->saveEmployee(
            $request,
            $entityManager,
            $employee,
            "Modifier l'employé"
        );
    }

    #[Route('/{id}/delete', name: 'employee_delete', methods: ['POST'])]
    public function delete(
        int $id,
        Request $request,
        EntityManagerInterface $entityManager,
    ): Response {
        $employee = $entityManager->getRepository(Employee::class)->find($id);
        if (!$employee) {
            throw $this->createNotFoundException('Employé introuvable.');
        }

        $this->assertEntreprise($employee->entreprise);

        $token = $request->request->get('_token');
        if ($this->isCsrfTokenValid('del' . $employee->id, $token)) {
            $entityManager->remove($employee);
            $entityManager->flush();
            $this->addFlash('success', 'Employé supprimé.');
        }

        return $this->redirectToRoute('employee_index');
    }

    private function saveEmployee(
        Request $request,
        EntityManagerInterface $entityManager,
        Employee $employee,
        string $title,
    ): Response {
        $formBuilder = $this->createFormBuilder($employee);

        $formBuilder->add('matricule', TextType::class, [
            'label' => 'Matricule',
        ]);
        $formBuilder->add('firstName', TextType::class, [
            'label' => 'Prénom',
        ]);
        $formBuilder->add('lastName', TextType::class, [
            'label' => 'Nom',
        ]);
        $formBuilder->add('gender', ChoiceType::class, [
            'label' => 'Genre',
            'choices' => [
                'Homme' => 'M',
                'Femme' => 'F',
            ],
        ]);
        $formBuilder->add('email', EmailType::class, [
            'label' => 'E-mail',
        ]);
        $formBuilder->add('phone', TextType::class, [
            'label' => 'Téléphone',
            'required' => false,
        ]);
        $formBuilder->add('city', TextType::class, [
            'label' => 'Ville',
            'required' => false,
        ]);
        $formBuilder->add('position', TextType::class, [
            'label' => 'Poste',
        ]);
        $formBuilder->add('department', EntityType::class, [
            'label' => 'Département',
            'class' => Department::class,
            'placeholder' => '— Choisir —',
            'required' => false,
            'query_builder' => function ($departmentRepository) {
                $queryBuilder = $departmentRepository->createQueryBuilder('department');
                $queryBuilder->andWhere('department.entreprise = :entreprise');
                $queryBuilder->setParameter('entreprise', $this->getEntreprise());
                $queryBuilder->orderBy('department.name', 'ASC');
                return $queryBuilder;
            },
        ]);
        $formBuilder->add('hireDate', DateType::class, [
            'label' => "Date d'embauche",
            'widget' => 'single_text',
            'input' => 'datetime',
        ]);
        $formBuilder->add('contractType', ChoiceType::class, [
            'label' => 'Type de contrat',
            'choices' => [
                'CDI' => 'CDI',
                'CDD' => 'CDD',
                'Stage' => 'Stage',
                'Freelance' => 'Freelance',
            ],
        ]);
        $formBuilder->add('baseSalary', NumberType::class, [
            'label' => 'Salaire de base (DT)',
        ]);
        $formBuilder->add('leaveBalance', IntegerType::class, [
            'label' => 'Solde de congé (jours)',
            'attr' => ['min' => 0],
        ]);

        $form = $formBuilder->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $employee->entreprise = $this->getEntreprise();

            $entityManager->persist($employee);
            $entityManager->flush();

            $this->addFlash('success', 'Enregistré avec succès.');
            return $this->redirectToRoute('employee_index');
        }

        return $this->render('crud/form.html.twig', [
            'form' => $form,
            'title' => $title,
            'back' => 'employee_index',
        ]);
    }

    private function getEntreprise(): Entreprise
    {
        $user = $this->getUser();

        if (!$user instanceof User || !$user->getEntreprise()) {
            throw $this->createAccessDeniedException('Aucune entreprise associée à ce compte RH.');
        }

        return $user->getEntreprise();
    }

    private function assertEntreprise(?Entreprise $entreprise): void
    {
        $currentEntreprise = $this->getEntreprise();

        if (!$entreprise || $entreprise->getId() !== $currentEntreprise->getId()) {
            throw $this->createNotFoundException();
        }
    }
}
