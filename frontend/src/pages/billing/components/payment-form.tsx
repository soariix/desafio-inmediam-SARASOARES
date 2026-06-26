import 'react-credit-cards-2/dist/es/styles-compiled.css'

import { zodResolver } from '@hookform/resolvers/zod'
import { Button, Input, Label } from '@inmediam/ui'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { AxiosError } from 'axios'
import { Loader2 } from 'lucide-react'
import { useState } from 'react'
import Cards, { Focused } from 'react-credit-cards-2'
import { useForm } from 'react-hook-form'
import { toast } from 'sonner'
import { z } from 'zod'

import { api } from '@/lib/react-query'

const paymentSchema = z.object({
  cardNumber: z
    .string()
    .min(13, 'Número do cartão inválido')
    .max(19, 'Número do cartão inválido')
    .regex(/^\d+$/, 'Use apenas números'),
  holderName: z.string().min(1, 'Informe o nome do titular'),
  expiryDate: z
    .string()
    .regex(/^(0[1-9]|1[0-2])\/\d{2}$/, 'Use o formato MM/AA'),
  cvv: z.string().regex(/^\d{3,4}$/, 'CVV inválido'),
})

type PaymentFormData = z.infer<typeof paymentSchema>

interface PaymentFormProps {
  billingId: string
  amount: number
}

export function PaymentForm({ billingId, amount }: PaymentFormProps) {
  const [focused, setFocused] = useState<Focused>('')
  const queryClient = useQueryClient()

  const {
    register,
    handleSubmit,
    watch,
    formState: { errors },
  } = useForm<PaymentFormData>({
    resolver: zodResolver(paymentSchema),
    defaultValues: { cardNumber: '', holderName: '', expiryDate: '', cvv: '' },
  })

  const watchedValues = watch()

  const { mutateAsync: submitPayment, isPending, isSuccess } = useMutation({
    mutationFn: (data: PaymentFormData) =>
      api.post(`/billing/${billingId}/pay`, {
        card_number: data.cardNumber,
        card_holder_name: data.holderName,
        expiry_date: data.expiryDate,
        cvv: data.cvv,
        amount,
      }),
    onSuccess: () => {
      toast.success('Pagamento realizado com sucesso!')
      queryClient.invalidateQueries({ queryKey: ['billing', billingId] })
    },
    onError: (error: AxiosError<{ error?: string }>) => {
      toast.error(
        error.response?.data?.error ?? 'Não foi possível processar o pagamento.',
      )
    },
  })

  function handlePayment(data: PaymentFormData) {
    if (isPending || isSuccess) return
    submitPayment(data)
  }

  return (
    <div className="w-full rounded-lg border border-border bg-card p-6 shadow-sm">
      <h2 className="mb-6 text-lg font-semibold text-foreground">
        Dados do cartão
      </h2>

      <div className="mb-6">
        <Cards
          number={watchedValues.cardNumber || ''}
          name={watchedValues.holderName || ''}
          expiry={watchedValues.expiryDate || ''}
          cvc={watchedValues.cvv || ''}
          focused={focused}
        />
      </div>

      <form onSubmit={handleSubmit(handlePayment)} className="space-y-4">
        <div className="space-y-2">
          <Label htmlFor="cardNumber">Número do cartão</Label>
          <Input
            id="cardNumber"
            placeholder="0000 0000 0000 0000"
            maxLength={19}
            {...register('cardNumber', {
              onChange: (e) => {
                e.target.value = e.target.value.replace(/\D/g, '').slice(0, 19)
              },
            })}
            onFocus={() => setFocused('number')}
          />
          {errors.cardNumber && (
            <p className="text-sm text-error-500">
              {errors.cardNumber.message}
            </p>
          )}
        </div>

        <div className="space-y-2">
          <Label htmlFor="holderName">Nome do titular</Label>
          <Input
            id="holderName"
            placeholder="JOÃO M A SILVA"
            {...register('holderName')}
            onFocus={() => setFocused('name')}
          />
          {errors.holderName && (
            <p className="text-sm text-error-500">
              {errors.holderName.message}
            </p>
          )}
        </div>

        <div className="grid grid-cols-2 gap-4">
          <div className="space-y-2">
            <Label htmlFor="expiryDate">Validade</Label>
            <Input
              id="expiryDate"
              placeholder="MM/AA"
              maxLength={5}
              {...register('expiryDate', {
                onChange: (e) => {
                
                  let v = e.target.value.replace(/\D/g, '')
                  if (v.length >= 3) v = v.slice(0, 2) + '/' + v.slice(2, 4)
                  e.target.value = v
                },
              })}
              onFocus={() => setFocused('expiry')}
            />
            {errors.expiryDate && (
              <p className="text-sm text-error-500">
                {errors.expiryDate.message}
              </p>
            )}
          </div>

          <div className="space-y-2">
            <Label htmlFor="cvv">CVV</Label>
            <Input
              id="cvv"
              placeholder="123"
              {...register('cvv')}
              onFocus={() => setFocused('cvc')}
            />
            {errors.cvv && (
              <p className="text-sm text-error-500">{errors.cvv.message}</p>
            )}
          </div>
        </div>

        <Button
          type="submit"
          className="w-full"
          disabled={isPending || isSuccess}
        >
          {isPending ? (
            <>
              <Loader2 className="mr-2 h-4 w-4 animate-spin" />
              Processando...
            </>
          ) : isSuccess ? (
            'Pago'
          ) : (
            'Pagar'
          )}
        </Button>
      </form>
    </div>
  )
}