<?php

namespace App\Form;

use App\Entity\Reservation;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Range;

class EmpruntType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('reservation', EntityType::class, [
                'class' => Reservation::class,
                'choices' => $options['reservations'],
                'choice_label' => static function (Reservation $reservation): string {
                    return sprintf(
                        '%s — %s (réservé le %s)',
                        $reservation->getLivre()?->getTitre() ?? 'Livre inconnu',
                        $reservation->getEtudiant()?->getNomComplet() ?? 'Étudiant inconnu',
                        $reservation->getDateReservation()?->format('d/m/Y H:i') ?? '—',
                    );
                },
                'label' => 'Réservation à honorer',
                'placeholder' => 'Choisir une réservation active',
                'mapped' => false,
                'required' => false,
                'constraints' => [
                    new NotBlank(message: 'Veuillez choisir une réservation.'),
                ],
            ])
            ->add('dureeJours', IntegerType::class, [
                'label' => 'Durée de l’emprunt (jours)',
                'mapped' => false,
                'data' => 14,
                'constraints' => [
                    new NotBlank(message: 'Veuillez saisir une durée.'),
                    new Range(min: 1, max: 90, notInRangeMessage: 'La durée doit être comprise entre {{ min }} et {{ max }} jours.'),
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'reservations' => [],
        ]);
        $resolver->setAllowedTypes('reservations', 'array');
    }
}
