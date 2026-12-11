export function validNewPassword(password: string, confirmation: string): boolean {
  const length = [...password].length
  return length >= 8 && length <= 128 && /\p{Lu}/u.test(password) && /\p{Ll}/u.test(password)
    && /\p{N}/u.test(password) && /[\p{S}\p{P}]/u.test(password) && password === confirmation
}

export const passwordRequirements = {
  en: '8–128 characters, with an uppercase letter, lowercase letter, number and special character. Known compromised passwords are rejected.',
  ar: 'من 8 إلى 128 حرفًا، مع حرف كبير وصغير ورقم ورمز خاص. تُرفض كلمات المرور المعروفة بالتسريب.',
}
