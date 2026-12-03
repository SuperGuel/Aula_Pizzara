use base64::{engine::general_purpose::URL_SAFE_NO_PAD, Engine};
use hmac::{Hmac, Mac};
use serde::Deserialize;
use sha2::Sha256;

type HmacSha256 = Hmac<Sha256>;

#[derive(Debug, Clone, Deserialize, PartialEq)]
pub struct Claims {
    pub iss: String,
    pub aud: String,
    pub sub: String,
    pub name: String,
    pub role: String,
    pub lesson: u64,
    pub exp: u64,
}

#[derive(Debug, PartialEq)]
pub enum AuthError {
    Malformed,
    BadSignature,
    Expired,
    WrongAudience,
}

#[derive(Deserialize)]
struct Header {
    alg: String,
}

/// Revisa un JWT HS256 firmado con el secreto compartido con Laravel.
pub fn verify(token: &str, secret: &str, now_secs: u64) -> Result<Claims, AuthError> {
    let parts: Vec<&str> = token.split('.').collect();
    if parts.len() != 3 {
        return Err(AuthError::Malformed);
    }
    let header: Header = decode_json(parts[0])?;
    if header.alg != "HS256" {
        return Err(AuthError::Malformed);
    }
    let sig = URL_SAFE_NO_PAD
        .decode(parts[2])
        .map_err(|_| AuthError::Malformed)?;
    let mut mac =
        HmacSha256::new_from_slice(secret.as_bytes()).map_err(|_| AuthError::Malformed)?;
    mac.update(format!("{}.{}", parts[0], parts[1]).as_bytes());
    mac.verify_slice(&sig)
        .map_err(|_| AuthError::BadSignature)?;

    let claims: Claims = decode_json(parts[1])?;
    if claims.aud != "pizarra-rt" {
        return Err(AuthError::WrongAudience);
    }
    if claims.exp <= now_secs {
        return Err(AuthError::Expired);
    }
    Ok(claims)
}

fn decode_json<T: for<'a> Deserialize<'a>>(part: &str) -> Result<T, AuthError> {
    let bytes = URL_SAFE_NO_PAD
        .decode(part)
        .map_err(|_| AuthError::Malformed)?;
    serde_json::from_slice(&bytes).map_err(|_| AuthError::Malformed)
}

/// Crea un ticket (lo usan las pruebas; en producción lo hace Laravel).
pub fn sign(claims_json: &str, secret: &str) -> String {
    let header = URL_SAFE_NO_PAD.encode(r#"{"alg":"HS256","typ":"JWT"}"#);
    let payload = URL_SAFE_NO_PAD.encode(claims_json);
    let mut mac = HmacSha256::new_from_slice(secret.as_bytes()).unwrap();
    mac.update(format!("{header}.{payload}").as_bytes());
    let sig = URL_SAFE_NO_PAD.encode(mac.finalize().into_bytes());
    format!("{header}.{payload}.{sig}")
}

#[cfg(test)]
mod tests {
    use super::*;

    fn claims(exp: u64, aud: &str) -> String {
        format!(
            r#"{{"iss":"aula-sync-web","aud":"{aud}","sub":"7","name":"Ana","role":"alumno","lesson":3,"exp":{exp}}}"#
        )
    }

    #[test]
    fn ticket_valido() {
        let t = sign(&claims(2000, "pizarra-rt"), "secreto");
        let c = verify(&t, "secreto", 1000).unwrap();
        assert_eq!(c.sub, "7");
        assert_eq!(c.lesson, 3);
    }

    #[test]
    fn firma_incorrecta() {
        let t = sign(&claims(2000, "pizarra-rt"), "secreto");
        assert_eq!(verify(&t, "otro", 1000), Err(AuthError::BadSignature));
    }

    #[test]
    fn ticket_vencido() {
        let t = sign(&claims(500, "pizarra-rt"), "secreto");
        assert_eq!(verify(&t, "secreto", 1000), Err(AuthError::Expired));
    }

    #[test]
    fn audiencia_incorrecta() {
        let t = sign(&claims(2000, "otra-app"), "secreto");
        assert_eq!(verify(&t, "secreto", 1000), Err(AuthError::WrongAudience));
    }

    #[test]
    fn basura() {
        assert_eq!(verify("hola", "secreto", 1), Err(AuthError::Malformed));
    }
}
